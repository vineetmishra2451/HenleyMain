<?php

declare(strict_types=1);

namespace App\Livewire\Storefront;

use App\Enums\ReviewStatus;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\HomepageSection;
use App\Models\JournalPost;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Livewire\Component;

class HomePage extends Component
{
    public function render(): \Illuminate\Contracts\View\View
    {
        /** @var Collection<int, HomepageSection> $sections */
        $sections = \App\Support\SafeCache::remember(['homepage'], 'storefront_homepage_sections', 3600, function (): Collection {
            return HomepageSection::active()->get();
        });

        /** @var Collection<int, Category> $featuredCollections */
        $featuredCollections = \App\Support\SafeCache::remember(['categories'], 'homepage_featured_collections', 3600, function (): Collection {
            return Category::where('is_featured', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->withCount('products')
                ->with('parent')
                ->take(8)
                ->get();
        });

        /** @var int $totalCategoriesCount */
        $totalCategoriesCount = \App\Support\SafeCache::remember(['categories'], 'homepage_categories_count', 3600, function (): int {
            return Category::count();
        });

        /** @var Collection<int, Product> $featuredProducts */
        $featuredProducts = \App\Support\SafeCache::remember(['products', 'homepage'], 'homepage_featured_products', 3600, function (): Collection {
            return Product::active()
                ->featured()
                ->with(['images', 'categories'])
                ->take(6)
                ->get();
        });

        /** @var Collection<int, Product> $bestsellers */
        $bestsellers = \App\Support\SafeCache::remember(['products', 'homepage'], 'homepage_bestsellers', 3600, function (): Collection {
            return Product::active()
                ->bestseller()
                ->with(['images', 'categories'])
                ->take(4)
                ->get();
        });

        /** @var Collection<int, JournalPost> $recentPosts */
        $recentPosts = \App\Support\SafeCache::remember(['articles', 'homepage'], 'homepage_recent_posts', 3600, function (): Collection {
            return JournalPost::where('is_published', true)
                ->latest('published_at')
                ->take(3)
                ->get();
        });

        /** @var Coupon|null $activeCoupon */
        $activeCoupon = \App\Support\SafeCache::remember(['promotions', 'homepage'], 'homepage_active_coupon', 3600, function (): ?Coupon {
            return Coupon::active()->first();
        });

        /** @var Collection<int, Review> $reviews */
        $reviews = \App\Support\SafeCache::remember(['reviews', 'homepage'], 'homepage_featured_reviews', 3600, function (): Collection {
            return Review::where('status', ReviewStatus::APPROVED)
                ->where('rating', '>=', 4)
                ->with('product')
                ->latest('published_at')
                ->take(6)
                ->get();
        });

        return view('livewire.storefront.home-page', [
            'sections' => $sections,
            'featuredCollections' => $featuredCollections,
            'totalCategoriesCount' => $totalCategoriesCount,
            'featuredProducts' => $featuredProducts,
            'bestsellers' => $bestsellers,
            'recentPosts' => $recentPosts,
            'activeCoupon' => $activeCoupon,
            'reviews' => $reviews,
        ])->layout('components.layouts.storefront', [
            'title' => 'Pure leaf. Pure intent.',
            'transparentHero' => true,
        ]);
    }
}
