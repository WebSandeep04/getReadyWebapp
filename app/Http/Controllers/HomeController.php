<?php

namespace App\Http\Controllers;

use App\Models\Cloth;
use App\Models\Brand;
use Illuminate\Http\Request;

use App\Models\Category;

class HomeController extends Controller
{
    /**
     * Show the home page with clothes data.
     */
    public function index(Request $request)
    {
        $categories = Category::all();
        $categoryId = $request->get('category_id');

        $buyerLat = $request->filled('lat') && is_numeric($request->lat)
            ? (float) $request->lat
            : (auth()->check() && auth()->user()->latitude ? (float) auth()->user()->latitude : null);
        $buyerLng = $request->filled('lng') && is_numeric($request->lng)
            ? (float) $request->lng
            : (auth()->check() && auth()->user()->longitude ? (float) auth()->user()->longitude : null);

        $applyDistance = function ($q) use ($buyerLat, $buyerLng) {
            if ($buyerLat !== null && $buyerLng !== null) {
                $latExpr = 'COALESCE(clothes.latitude, (SELECT u.latitude FROM users u WHERE u.id = clothes.user_id))';
                $lngExpr = 'COALESCE(clothes.longitude, (SELECT u.longitude FROM users u WHERE u.id = clothes.user_id))';
                $haversine = "(6371 * ACOS(LEAST(1, GREATEST(-1, COS(RADIANS(?)) * COS(RADIANS({$latExpr})) * COS(RADIANS({$lngExpr}) - RADIANS(?)) + SIN(RADIANS(?)) * SIN(RADIANS({$latExpr}))))))";
                $q->select('clothes.*')
                  ->selectRaw("CASE WHEN {$latExpr} IS NOT NULL AND {$lngExpr} IS NOT NULL THEN {$haversine} ELSE NULL END AS distance_km", [$buyerLat, $buyerLng, $buyerLat]);
            }
        };

        $query = Cloth::with(['images', 'user', 'brand'])
            ->where('is_available', true)
            ->where('is_approved', 1);

        $applyDistance($query);

        if ($categoryId) {
            $query->where('category_id', $categoryId);
        }

        if ($buyerLat !== null && $buyerLng !== null) {
            $query->orderByRaw('distance_km IS NULL ASC')->orderBy('distance_km', 'asc');
        } else {
            $query->inRandomOrder();
        }

        $clothes = $query->take(8)->get();

        if ($request->ajax()) {
            return response()->json([
                'html' => view('clothes.partials.products-grid', compact('clothes'))->render(),
                'category_url' => $categoryId ? route('clothes.index', [], false) . '?categories[]=' . $categoryId : route('clothes.index', [], false)
            ]);
        }

        $latestQuery = Cloth::with(['images', 'user', 'brand'])
            ->where('is_available', true)
            ->where('is_approved', 1);
        $applyDistance($latestQuery);
        $latestClothes = $latestQuery->latest()->take(12)->get();

        $brands = Brand::all();
        $showHero = true;

        return view('home', compact('clothes', 'latestClothes', 'brands', 'showHero', 'categories'));
    }
} 