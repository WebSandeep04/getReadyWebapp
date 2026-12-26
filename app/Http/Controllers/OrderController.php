<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderPickup;
use App\Models\Payment;
use App\Models\Notification;
use App\Services\AvailabilityService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OrderController extends Controller
{
    public function index()
    {
        $showFilters = false;

        $orders = Order::with(['payments', 'shipments', 'invoices', 'pickup', 'pickups', 'items.cloth.user'])
            ->where('buyer_id', Auth::id())
            ->where('status', '!=', 'Pending')
            ->latest()
            ->paginate(10);

        return view('orders.index', compact('orders', 'showFilters'));
    }

    public function sales()
    {
        $showFilters = false;
        $userId = Auth::id();

        // Get orders that contain items belonging to the current user
        $orders = Order::whereHas('items.cloth', function ($query) use ($userId) {
                $query->where('user_id', $userId);
            })
            ->where('status', '!=', 'Pending')
            ->with(['items' => function ($query) use ($userId) {
                // Filter items to only show those belonging to the current user (in case of mixed carts)
                $query->whereHas('cloth', function ($q) use ($userId) {
                    $q->where('user_id', $userId);
                })->with(['cloth' => function($q) {
                    $q->with(['category', 'brand', 'size', 'color', 'fabric', 'condition', 'fitType', 'bottomType']);
                }]);
            }, 'buyer', 'payments', 'invoices', 'pickup', 'pickups'])
            ->latest()
            ->paginate(10);

        return view('orders.sales', compact('orders', 'showFilters'));
    }

    public function transactions()
    {
        $userId = Auth::id();
        
        // 1. Payments made by the user (as Buyer) - Debits
        $debits = Payment::whereHas('order', function($q) use ($userId) {
            $q->where('buyer_id', $userId);
        })
        ->with('order')
        ->get()
        ->map(function($payment) {
            return (object) [
                'date' => $payment->paid_at ?? $payment->created_at,
                'order_id' => $payment->order_id,
                'transaction_id' => $payment->transaction_id,
                'method' => $payment->payment_method,
                'status' => $payment->payment_status,
                'amount' => $payment->amount,
                'type' => 'debit',
                'description' => 'Payment for Order'
            ];
        });

        // 2. Payouts received by the user (as Seller) - Credits
        $payouts = Order::whereHas('items.cloth', function($q) use ($userId) {
            $q->where('user_id', $userId);
        })
        ->where('is_seller_paid', true)
        ->with(['items.cloth', 'extensions' => function($q) {
            $q->where('status', 'paid');
        }])
        ->get()
        ->map(function($order) use ($userId) {
            $netAmount = 0;
            foreach ($order->items as $item) {
                if ($item->cloth && $item->cloth->user_id == $userId) {
                    $sCommGst = ($item->seller_commission ?? 0) * 0.18;
                    $gstShare = ($item->rent_gst ?? 0);
                    if ($item->purchase_type === 'buy' && !$item->is_seller_gst) {
                        $gstShare = 0;
                    }
                    $netAmount += ($item->base_rent ?? 0) + $gstShare - (($item->seller_commission ?? 0) + $sCommGst + ($item->tcs_amount ?? 0));
                }
            }
            // Add extensions share
            $netAmount += (float) $order->extensions->sum('seller_net_amount');

            return (object) [
                'date' => $order->seller_paid_at ?? $order->updated_at,
                'order_id' => $order->id,
                'transaction_id' => 'PAYOUT-' . str_pad($order->id, 5, '0', STR_PAD_LEFT),
                'method' => 'Platform Payout',
                'status' => 'Paid',
                'amount' => $netAmount,
                'type' => 'credit',
                'description' => 'Seller Earnings'
            ];
        });

        // 3. Security returns received by the user (as Buyer) - Credits
        $securityReturns = Order::where('buyer_id', $userId)
            ->where('is_security_returned', true)
            ->get()
            ->map(function($order) {
                return (object) [
                    'date' => $order->security_returned_at ?? $order->updated_at,
                    'order_id' => $order->id,
                    'transaction_id' => 'SEC-' . str_pad($order->id, 5, '0', STR_PAD_LEFT),
                    'method' => 'Security Refund',
                    'status' => 'Paid',
                    'amount' => $order->security_amount,
                    'type' => 'credit',
                    'description' => 'Security Deposit Return'
                ];
            });

        $allTransactions = $debits->concat($payouts)->concat($securityReturns)->sortByDesc('date');

        // Manual Pagination
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $perPage = 15;
        $currentItems = $allTransactions->slice(($currentPage - 1) * $perPage, $perPage)->values();
        $payments = new LengthAwarePaginator($currentItems, $allTransactions->count(), $perPage);
        $payments->setPath(request()->url());

        return view('orders.transactions', compact('payments'));
    }

    public function cancel($id)
    {
        $order = Order::with(['items.cloth', 'payments'])->where('buyer_id', Auth::id())->findOrFail($id);

        if (!in_array($order->status, ['Pending', 'Confirmed'])) {
            return back()->with('error', 'Only Pending or Confirmed orders before pickup can be cancelled.');
        }

        // Cancel order
        $order->status = 'Cancelled';
        $order->save();

        // Restore stock and availability
        $availabilityService = app(AvailabilityService::class);
        foreach ($order->items as $item) {
            $cloth = $item->cloth;
            if ($cloth) {
                $cloth->sku = $cloth->sku + 1;
                $cloth->is_available = true;
                $cloth->save();

                if ($item->purchase_type !== 'buy') {
                    $availabilityService->restoreAvailabilityForOrder($cloth->id, $order->id);
                }
            }
        }

        // Refund payments via Razorpay API
        $paidPayments = $order->payments()->whereIn('payment_status', ['Paid', 'Success', 'paid', 'success'])->get();
        foreach ($paidPayments as $payment) {
            // Check if it's a Razorpay payment and we have a transaction ID
            if (str_contains(strtolower($payment->payment_method), 'razorpay') && $payment->transaction_id) {
                try {
                    $keyId = config('services.razorpay.key_id');
                    $keySecret = config('services.razorpay.key_secret');
                    
                    Http::withBasicAuth($keyId, $keySecret)
                        ->post("https://api.razorpay.com/v1/payments/{$payment->transaction_id}/refund", [
                            'amount' => (int) round($payment->amount * 100)
                        ]);
                } catch (Exception $e) {
                    Log::error('Razorpay Refund Failed for Order ID ' . $order->id . ': ' . $e->getMessage());
                }
            }

            $payment->payment_status = 'Refunded';
            $payment->save();
        }

        return back()->with('success', 'Order cancelled successfully and full refund initiated.');
    }

    /**
     * Seller confirms in-person cloth handover with buyer photo and GPS coordinates.
     */
    public function confirmHandover(Request $request, $id)
    {
        $sellerId = Auth::id();
        $order = Order::with('items.cloth')->whereHas('items.cloth', function ($q) use ($sellerId) {
            $q->where('user_id', $sellerId);
        })->findOrFail($id);

        if (in_array($order->status, ['Pending', 'Cancelled', 'Returned'])) {
            return back()->with('error', 'Pickup cannot be confirmed for this order status.');
        }

        $alreadyPickedUp = OrderPickup::where('order_id', $order->id)
            ->where('seller_id', $sellerId)
            ->whereNotNull('pickup_photo')
            ->exists();

        if ($alreadyPickedUp) {
            return back()->with('error', 'You have already confirmed pickup for your items in this order.');
        }

        $request->validate([
            'pickup_photo' => 'required|image|mimes:jpeg,png,jpg,webp|max:5120',
            'pickup_latitude' => 'required|numeric|between:-90,90',
            'pickup_longitude' => 'required|numeric|between:-180,180',
        ]);

        $photoPath = $request->file('pickup_photo')->store('handovers', 'public');

        OrderPickup::updateOrCreate(
            ['order_id' => $order->id, 'seller_id' => $sellerId],
            [
                'buyer_id' => $order->buyer_id,
                'pickup_photo' => $photoPath,
                'pickup_latitude' => $request->pickup_latitude,
                'pickup_longitude' => $request->pickup_longitude,
                'picked_up_at' => now(),
                'status' => 'picked_up',
            ]
        );

        // Determine if all sellers in this order have confirmed pickup
        $totalSellers = $order->items->pluck('cloth.user_id')->filter()->unique()->count();
        $pickedUpSellers = OrderPickup::where('order_id', $order->id)
            ->whereNotNull('pickup_photo')
            ->distinct('seller_id')
            ->count('seller_id');

        $newStatus = ($pickedUpSellers >= $totalSellers) ? 'Picked Up' : 'Partially Picked Up';

        $order->update([
            'pickup_photo' => $photoPath,
            'pickup_latitude' => $request->pickup_latitude,
            'pickup_longitude' => $request->pickup_longitude,
            'picked_up_at' => now(),
            'delivered_at' => $order->delivered_at ?? now(),
            'status' => $newStatus,
        ]);

        Notification::create([
            'user_id' => $order->buyer_id,
            'title' => 'Cloth Picked Up — Rental Active',
            'message' => "Seller confirmed pickup for Order #{$order->id}.",
            'type' => 'success',
            'icon' => 'bi-camera-fill',
            'data' => ['order_id' => $order->id],
            'read' => false,
        ]);

        return back()->with('success', 'Pickup confirmed with photo!');
    }

    /**
     * Buyer confirms returning the rented cloth to a specific seller with photo and location.
     */
    public function confirmReturn(Request $request, $id)
    {
        $order = Order::with('items.cloth')->where('buyer_id', Auth::id())->findOrFail($id);

        if (!in_array($order->status, ['Picked Up', 'Partially Picked Up', 'Delivered', 'Partially Returned'])) {
            return back()->with('error', 'Only picked up orders can be marked as returned.');
        }

        $request->validate([
            'return_photo' => 'required|image|mimes:jpeg,png,jpg,webp|max:5120',
            'return_latitude' => 'required|numeric|between:-90,90',
            'return_longitude' => 'required|numeric|between:-180,180',
            'seller_id' => 'nullable|integer',
        ]);

        $firstItem = $order->items->first();
        $sellerId = $request->input('seller_id') ?: ($firstItem && $firstItem->cloth ? $firstItem->cloth->user_id : null);

        $photoPath = $request->file('return_photo')->store('returns', 'public');

        OrderPickup::updateOrCreate(
            ['order_id' => $order->id, 'seller_id' => $sellerId],
            [
                'buyer_id' => $order->buyer_id,
                'return_photo' => $photoPath,
                'return_latitude' => $request->return_latitude,
                'return_longitude' => $request->return_longitude,
                'returned_at' => now(),
                'status' => 'returned',
            ]
        );

        // Determine if all rental sellers in this order have received returns
        $rentalSellerIds = $order->items
            ->where('purchase_type', '!=', 'buy')
            ->pluck('cloth.user_id')
            ->filter()
            ->unique();

        $returnedSellers = OrderPickup::where('order_id', $order->id)
            ->whereNotNull('return_photo')
            ->distinct('seller_id')
            ->count('seller_id');

        $newStatus = ($returnedSellers >= $rentalSellerIds->count()) ? 'Returned' : 'Partially Returned';

        $order->update([
            'return_photo' => $photoPath,
            'return_latitude' => $request->return_latitude,
            'return_longitude' => $request->return_longitude,
            'returned_to_seller_at' => now(),
            'status' => $newStatus,
        ]);

        // Notify the specific seller
        if ($sellerId) {
            Notification::create([
                'user_id' => $sellerId,
                'title' => 'Cloth Returned by Buyer',
                'message' => "Buyer uploaded return proof photo for Order #{$order->id} and marked it as returned.",
                'type' => 'success',
                'icon' => 'bi-check2-all',
                'data' => ['order_id' => $order->id],
                'read' => false,
            ]);
        }

        return back()->with('success', 'Cloth return confirmed with photo!');
    }
}

