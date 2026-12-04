<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\PostalLocationService;
use App\Services\ReferralProgramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StorefrontContentController extends Controller
{
    public function checkPincode(Request $request, PostalLocationService $service): JsonResponse
    {
        $pincode = (string) $request->query('pincode', '');

        return response()->json($service->checkPincode($pincode));
    }

    public function validateReferral(Request $request, ReferralProgramService $service): JsonResponse
    {
        $code = (string) $request->query('code', '');
        $amount = (float) $request->query('amount', 0);

        $authUser = null;
        if ($bearer = $request->bearerToken()) {
            $authUser = User::findByApiToken($bearer);
        } elseif ($request->user() instanceof User) {
            $authUser = $request->user();
        }

        return response()->json($service->validateCode($code, $amount, $authUser?->id));
    }

    public function products(Request $request): JsonResponse
    {
        $query = Product::withoutGlobalScopes()
            ->where('status', ProductStatus::PUBLISHED)
            ->with(['categories', 'variants', 'images']);

        if ($categorySlug = trim((string) $request->query('category', ''))) {
            $query->whereHas('categories', fn ($q) => $q->where('slug', $categorySlug));
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('short_description', 'ilike', "%{$search}%");
            });
        }

        $products = $query->orderByDesc('is_featured')->orderBy('id')->get()->map(function (Product $p): array {
            $primaryCategory = $p->categories->first();

            return [
                'id' => $p->slug,
                'dbId' => $p->id,
                'name' => $p->name,
                'subtitle' => $p->short_description ?? '',
                'collection' => $primaryCategory?->name ?? 'Botanicals',
                'collectionSlug' => $primaryCategory?->slug ?? 'all',
                'numericPrice' => (float) $p->base_price,
                'price' => '₹' . number_format((float) $p->base_price, 0),
                'compareAt' => $p->compare_at_price ? '₹' . number_format((float) $p->compare_at_price, 0) : null,
                'rating' => (float) $p->rating_average,
                'reviewCount' => (int) $p->rating_count,
                'weights' => $p->variants->pluck('option_label')->values()->all(),
                'description' => $p->description ?? '',
            ];
        })->values()->all();

        $categories = Category::where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Category $c): array => [
                'id' => (string) $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
                'description' => $c->description ?? '',
            ])->values()->all();

        return response()->json([
            'products' => $products,
            'categories' => $categories,
        ]);
    }

    public function contact(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'subject' => ['nullable', 'string', 'max:160'],
            'message' => ['required', 'string', 'min:10', 'max:4000'],
        ]);

        $id = DB::table('contact_inquiries')->insertGetId([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'subject' => trim((string) ($validated['subject'] ?? 'General Inquiry')),
            'message' => trim($validated['message']),
            'status' => 'new',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'inquiryId' => $id,
            'message' => 'Your inquiry has been recorded. Our concierge team will respond within 24 hours.',
        ], 201);
    }

    public function newsletter(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email:rfc', 'max:190'],
            'source' => ['nullable', 'string', 'max:60'],
        ]);

        $email = strtolower(trim($validated['email']));

        DB::table('newsletter_subscribers')->updateOrInsert(
            ['email' => $email],
            [
                'source' => trim((string) ($validated['source'] ?? 'storefront')),
                'subscribed_at' => now(),
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Thank you for subscribing to Henley harvest dispatches.',
        ], 201);
    }
}
