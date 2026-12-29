<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\CartItem;
use App\Models\Cloth;
use Illuminate\Support\Facades\Auth;

class CartController extends Controller
{
    public function index()
    {
        $showFilters = false;
        $cartItems = [];
        
        if (Auth::check()) {
            $cartItems = Auth::user()->cartItems()->with(['cloth.images', 'cloth.size', 'cloth.condition'])->get();
        }
        
        return view('cart', compact('showFilters', 'cartItems'));
    }

    /**
     * Add item to cart (AJAX)
     */
    public function addToCart(Request $request)
    {
        if (!Auth::check()) {
            return response()->json(['success' => false, 'message' => 'Please login to add items to cart']);
        }

        // Log the incoming request for debugging
        \Log::info('Cart add request:', $request->all());

        $cloth = Cloth::findOrFail($request->cloth_id);

        if ($cloth->sku <= 0) {
            return response()->json(['success' => false, 'message' => 'This item is sold out']);
        }
        
        // Check if this is a buy request
        if ($request->has('purchase_type') && $request->purchase_type === 'buy') {
            // Validate buy request
            $request->validate([
                'cloth_id' => 'required|exists:clothes,id',
                'purchase_type' => 'required|in:buy',
            ]);
            
            // Check if item is available for purchase
            if (!$cloth->is_purchased) {
                return response()->json(['success' => false, 'message' => 'This item is not available for purchase']);
            }
            
            // Check if item is already in cart
            $existingItem = Auth::user()->cartItems()->where('cloth_id', $request->cloth_id)->first();
            
            if ($existingItem) {
                return response()->json(['success' => false, 'message' => 'Item is already in cart']);
            }
            
            // Calculate Purchase Price securely
            $priceService = new \App\Services\PriceCalculatorService();
            $purchasePricing = $priceService->calculatePurchase($cloth);
            $totalSellingPrice = $purchasePricing['total_buyer_pay'];

            // Add buy item to cart
            Auth::user()->cartItems()->create([
                'cloth_id' => $request->cloth_id,
                'quantity' => 1,
                'purchase_type' => 'buy',
                'total_selling_price' => $totalSellingPrice,
            ]);
            
            $message = 'Item added to cart for purchase';
        } else {
            // Validate rental request
            $request->validate([
                'cloth_id' => 'required|exists:clothes,id',
                'rental_start_date' => 'required|date|after_or_equal:today',
                'rental_end_date' => 'required|date|after:rental_start_date',
                'total_rental_cost' => 'required|numeric|min:0',
                'rental_days' => 'required|integer|min:1', // Minimum 1 day rental (next-day return)
            ]);

            // Backend Availability Check
            $isAvailable = $this->checkAvailability($cloth, $request->rental_start_date, $request->rental_end_date);
            if (!$isAvailable['success']) {
                return response()->json(['success' => false, 'message' => $isAvailable['message']], 422);
            }

            // Recalculate cost using the service
            $priceService = new \App\Services\PriceCalculatorService();
            $pricing = $priceService->calculate($cloth, $request->rental_days);
            $totalRentalCost = $pricing['total_buyer_pay'];
            
            // Check if item is already in cart
            $existingItem = Auth::user()->cartItems()->where('cloth_id', $request->cloth_id)->first();
            
            if ($existingItem) {
                // Update existing item with new rental dates
                $existingItem->update([
                    'rental_start_date' => $request->rental_start_date,
                    'rental_end_date' => $request->rental_end_date,
                    'total_rental_cost' => $totalRentalCost,
                    'rental_days' => $request->rental_days,
                ]);
                $message = 'Rental dates and price updated in cart';
            } else {
                Auth::user()->cartItems()->create([
                    'cloth_id' => $request->cloth_id,
                    'quantity' => 1,
                    'rental_start_date' => $request->rental_start_date,
                    'rental_end_date' => $request->rental_end_date,
                    'total_rental_cost' => $totalRentalCost,
                    'rental_days' => $request->rental_days,
                ]);
                $message = 'Item added to cart successfully';
            }
        }

        $cartCount = Auth::user()->cartItems()->count();

        // Log the success response
        \Log::info('Cart item added successfully', [
            'cloth_id' => $request->cloth_id,
            'cart_count' => $cartCount,
            'message' => $message
        ]);

        return response()->json([
            'success' => true,
            'message' => $message,
            'cartCount' => $cartCount
        ]);
    }

    /**
     * Remove item from cart (AJAX)
     */
    public function removeFromCart(Request $request)
    {
        if (!Auth::check()) {
            return response()->json(['success' => false, 'message' => 'Please login to manage cart']);
        }

        $request->validate([
            'cart_item_id' => 'required|exists:cart_items,id',
        ]);

        $cartItem = Auth::user()->cartItems()->findOrFail($request->cart_item_id);
        $cartItem->delete();

        $cartCount = Auth::user()->cartItems()->count();

        return response()->json([
            'success' => true,
            'message' => 'Item removed from cart',
            'cartCount' => $cartCount
        ]);
    }

    /**
     * Update cart item quantity (AJAX)
     */
    public function updateQuantity(Request $request)
    {
        if (!Auth::check()) {
            return response()->json(['success' => false, 'message' => 'Please login to manage cart']);
        }

        $request->validate([
            'cart_item_id' => 'required|exists:cart_items,id',
            'quantity' => 'required|integer|min:1',
        ]);

        $cartItem = Auth::user()->cartItems()->with('cloth')->findOrFail($request->cart_item_id);

        if ($request->quantity > $cartItem->cloth->sku) {
             return response()->json(['success' => false, 'message' => 'Requested quantity exceeds available stock (SKU: ' . $cartItem->cloth->sku . ')']);
        }

        $cartItem->update(['quantity' => $request->quantity]);

        $cartCount = Auth::user()->cartItems()->count();

        return response()->json([
            'success' => true,
            'message' => 'Quantity updated',
            'cartCount' => $cartCount
        ]);
    }

    /**
     * Get cart count (AJAX)
     */
    public function getCartCount()
    {
        if (!Auth::check()) {
            return response()->json(['cartCount' => 0]);
        }

        $cartCount = Auth::user()->cartItems()->count();
        return response()->json(['cartCount' => $cartCount]);
    }

    /**
     * Get cart items for checking rented status (AJAX)
     */
    public function getCartItems()
    {
        if (!Auth::check()) {
            return response()->json(['cartItems' => []]);
        }

        $cartItems = Auth::user()->cartItems()->with(['cloth.images', 'cloth.size'])->get();
        $items = $cartItems->map(function($item) {
            $cloth = $item->cloth;
            $price = ($item->purchase_type === 'buy') ? $item->total_selling_price : $item->total_rental_cost;
            
            return [
                'id' => $item->id,
                'cloth_id' => $item->cloth_id,
                'title' => $cloth->title,
                'image' => $cloth->images->count() ? asset('storage/' . $cloth->images->first()->image_path) : asset('images/placeholder.jpg'),
                'size' => $cloth->size->name ?? $cloth->size,
                'quantity' => $item->quantity,
                'purchase_type' => $item->purchase_type ?? 'rent',
                'price' => $price,
                'formatted_price' => '₹' . number_format($price)
            ];
        });

        $subtotal = $items->sum('price');

        return response()->json([
            'cartItems' => $items,
            'subtotal' => $subtotal,
            'formatted_subtotal' => '₹' . number_format($subtotal)
        ]);
    }

    /**
     * Check if dates are valid based on Availability Blocks
     */
    private function checkAvailability(Cloth $cloth, $start, $end)
    {
        $startDate = \Carbon\Carbon::parse($start);
        $endDate = \Carbon\Carbon::parse($end);

        // 1. Check Whitelist (Available Blocks)
        // If there are ANY 'available' blocks, the requested range MUST fall entirely within one of them.
        $availableBlocks = $cloth->availabilityBlocks()->where('type', 'available')->get();
        
        if ($availableBlocks->count() > 0) {
            $isCovered = false;
            foreach ($availableBlocks as $block) {
                $blockStart = \Carbon\Carbon::parse($block->start_date);
                $blockEnd = \Carbon\Carbon::parse($block->end_date);

                if ($startDate->gte($blockStart) && $endDate->lte($blockEnd)) {
                    $isCovered = true;
                    break;
                }
            }
            if (!$isCovered) {
                return ['success' => false, 'message' => 'Selected dates are not within available rental periods (Backend Check)'];
            }
        }

        // 2. Check Blacklist (Blocked Blocks)
        // Requested range must NOT overlap with any 'blocked' block
        $blockedBlocks = $cloth->availabilityBlocks()->where('type', 'blocked')->get();
        
        foreach ($blockedBlocks as $block) {
            $blockStart = \Carbon\Carbon::parse($block->start_date);
            $blockEnd = \Carbon\Carbon::parse($block->end_date);

            // Check overlap
            if ($startDate->lte($blockEnd) && $endDate->gte($blockStart)) {
                return ['success' => false, 'message' => 'Selected dates overlap with a blocked period (Backend Check)'];
            }
        }

        return ['success' => true];
    }
}
