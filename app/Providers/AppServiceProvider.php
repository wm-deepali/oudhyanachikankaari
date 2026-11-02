<?php

namespace App\Providers;

use App\Models\Wishlist;
use Illuminate\Support\ServiceProvider;
use App\Models\Cart;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Cache;
use App\Models\DynamicPage;
use App\Models\Announcement;
use App\Models\Collection;
use App\Models\GiftingOccasion;
use App\Models\Category;
use App\Models\Attribute;
use App\Models\GoogleSetting;
use App\Models\Product;
use App\Models\Setting;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot()
    {
        View::composer('*', function ($view) {

            // Ye closure har view par chalta hai, par `static` ki wajah se
            // asli kaam request me sirf EK baar hota hai.
            static $shared = null;

            if ($shared === null) {

                // ── Sabke liye same data: 10 min cache ──────────────────
                $catalog = Cache::remember('layout_shared_v1', 600, function () {
                    return [
                        'announcements' => Announcement::where('status', 1)->latest()->get(),

                        'headerCollections' => Collection::where('status', 1)
                            ->orderBy('sort_order')->get(),

                        'navbarCollections' => Collection::where('status', 1)
                            ->where('show_in_navbar', 1)
                            ->orderBy('sort_order')->get(),

                        'headerOccasions' => GiftingOccasion::where('status', 1)->get(),

                        'menuCategories' => Category::whereNull('parent_id')
                            ->where('status', 1)
                            ->orderBy('sort_order')->get(),

                        'headerAttributes' => Attribute::with('values')
                            ->where('show_in_navbar', 1)
                            ->where('status', 1)->get(),

                        'navbarCategories' => Category::with(['children' => function ($q) {
                                $q->where('status', 1)
                                    ->where('show_in_navbar', 1)
                                    ->orderBy('sort_order');
                            }])
                            ->whereNull('parent_id')
                            ->where('status', 1)
                            ->where('show_in_navbar', 1)
                            ->orderBy('sort_order')->get(),

                        'general' => Setting::first(),

                        'googleSetting' => GoogleSetting::current(),

                        'footerPages' => DynamicPage::where('status', 1)->get(),
                    ];
                });

                // ── User/session specific: cache NAHI karna ─────────────
                if (auth('customer')->check()) {
                    $cart = Cart::with(['items.product.images'])
                        ->where('user_id', auth('customer')->id())
                        ->first();
                } else {
                    $cart = Cart::with(['items.product.images'])
                        ->where('session_id', session()->getId())
                        ->first();
                }

                $wishlistIds = Wishlist::current()
                    ->where(function ($query) {
                        $query->whereNull('expires_at')
                            ->orWhere('expires_at', '>', now());
                    })
                    ->pluck('product_id')
                    ->toArray();

                $shared = $catalog + [
                    'globalCartCount' => $cart ? $cart->items->count() : 0,
                    'miniCart'        => $cart,
                    'wishlistIds'     => $wishlistIds,
                    'wishlistCount'   => Wishlist::where('session_id', session()->getId())->count(),
                ];
            }

            $view->with($shared);
        });
    }
}