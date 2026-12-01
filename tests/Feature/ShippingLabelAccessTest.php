<?php

use App\Models\ShippingLabel;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config()->set('services.easypost.key', 'EZTK_fake_test_key');
    Http::preventStrayRequests();
    Storage::fake('local');
});

test('a purchased label is downloaded to private storage and marked ready', function () {
    Http::fake(['https://example.test/label.pdf' => Http::response('%PDF-1.4 example bytes')]);
    $label = ShippingLabel::factory()->create(['status' => 'purchased', 'label_path' => null]);

    $this->actingAs($label->user)->get(route('shipping-labels.pdf', $label))->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    expect($label->fresh()->status)->toBe('ready');
    Storage::disk('local')->assertExists($label->fresh()->label_path);
});

test('a guest cannot view a PDF', function () {
    $label = ShippingLabel::factory()->create();
    Http::fake();

    $this->get(route('shipping-labels.pdf', $label))->assertRedirect(route('login'));
    Http::assertNothingSent();
});

test('another user gets 404 before any provider or storage access', function () {
    $label = ShippingLabel::factory()->create();
    Http::fake();

    $this->actingAs(User::factory()->create())->get(route('shipping-labels.pdf', $label))->assertNotFound();

    Http::assertNothingSent();
});

test('a failed PDF fetch keeps the purchase and can be retried without buying again', function () {
    $label = ShippingLabel::factory()->create(['status' => 'purchased', 'label_path' => null]);
    Http::fake(['https://example.test/label.pdf' => Http::sequence()
        ->push('unavailable', 503)
        ->push('%PDF-1.4 example bytes')]);

    $this->actingAs($label->user)->get(route('shipping-labels.pdf', $label))->assertRedirect(route('dashboard'));

    expect($label->fresh()->status)->toBe('purchased')
        ->and($label->fresh()->label_path)->toBeNull();

    $this->actingAs($label->user)->get(route('shipping-labels.pdf', $label))->assertOk();

    expect($label->fresh()->status)->toBe('ready');
    Http::assertSent(fn ($request) => $request->url() === 'https://example.test/label.pdf');
    Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/buy'));
});

test('a missing PDF URL is recovered from the shipment without buying again', function () {
    $label = ShippingLabel::factory()->create(['label_url' => null, 'label_path' => null]);
    Http::fake([
        'https://api.easypost.com/v2/shipments/'.$label->easypost_shipment_id => Http::response([
            'id' => $label->easypost_shipment_id,
            'postage_label' => ['label_url' => 'https://example.test/recovered.pdf'],
        ]),
        'https://example.test/recovered.pdf' => Http::response('%PDF-1.4 recovered'),
    ]);

    $this->actingAs($label->user)->get(route('shipping-labels.pdf', $label))->assertOk();

    expect($label->fresh()->label_url)->toBe('https://example.test/recovered.pdf')
        ->and($label->fresh()->status)->toBe('ready');
    Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/buy'));
});

test('invalid and oversized PDFs stay unavailable while preserving purchase metadata', function () {
    $label = ShippingLabel::factory()->create(['label_path' => null]);
    Http::fake(['https://example.test/label.pdf' => Http::sequence()
        ->push('not a PDF')
        ->push('%PDF-'.str_repeat('x', 10 * 1024 * 1024))]);

    for ($attempt = 0; $attempt < 2; $attempt++) {
        $this->actingAs($label->user)->get(route('shipping-labels.pdf', $label))->assertRedirect(route('dashboard'));

        expect($label->fresh()->status)->toBe('purchased')
            ->and($label->fresh()->label_path)->toBeNull();
    }
});

test('dashboard history contains only the current users purchased labels newest first', function () {
    $user = User::factory()->create();
    $older = ShippingLabel::factory()->for($user)->create(['created_at' => now()->subDay()]);
    $newer = ShippingLabel::factory()->for($user)->create(['created_at' => now()]);
    ShippingLabel::factory()->for($user)->create(['status' => 'pending_purchase']);
    ShippingLabel::factory()->create();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->component('dashboard')
            ->has('labels.data', 2)
            ->where('labels.data.0.id', $newer->id)
            ->where('labels.data.1.id', $older->id)
            ->missing('labels.data.0.label_url')
            ->missing('labels.data.0.label_path'));
});

test('dashboard history paginates only the signed-in users purchased labels', function () {
    $user = User::factory()->create();
    $createdAt = now()->startOfSecond();
    $labels = collect(range(1, 12))->map(fn () => ShippingLabel::factory()->for($user)->create([
        'created_at' => $createdAt,
    ]));
    ShippingLabel::factory()->for($user)->create(['status' => 'pending_purchase']);
    ShippingLabel::factory()->create();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->component('dashboard')
            ->has('labels.data', 10)
            ->where('labels.data.0.id', $labels[11]->id)
            ->where('labels.current_page', 1)
            ->where('labels.last_page', 2)
            ->where('labels.total', 12));

    $this->actingAs($user)->get(route('dashboard', ['page' => 2]))
        ->assertInertia(fn (Assert $page) => $page->component('dashboard')
            ->has('labels.data', 2)
            ->where('labels.data.0.id', $labels[1]->id)
            ->where('labels.current_page', 2)
            ->where('labels.total', 12));
});
