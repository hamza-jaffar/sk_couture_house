<?php

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Product\Models\Product;

test('returns a successful response with home page props and deferred groups', function () {
    $response = $this->get(route('home'));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('frontend/welcome')
            ->missing('banners')
            ->missing('featuredProducts')
            ->loadDeferredProps(['home-banners', 'home-featured', 'home-collections', 'home-new-arrivals'], fn (Assert $page) => $page
                ->has('banners')
                ->has('featuredProducts')
                ->has('collections')
                ->has('newArrivals')
            )
        );
});

test('includes published featured products even when out of stock and provides arrival fallback', function () {
    $product = Product::factory()
        ->featured()
        ->create([
            'status' => 'published',
            'stock' => 0,
        ]);
    Product::factory()->create([
        'status' => 'published',
        'stock' => 0,
    ]);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(['home-featured', 'home-new-arrivals'], fn (Assert $page) => $page
                ->where('featuredProducts.0.id', $product->id)
                ->has('newArrivals', 2)));
});
