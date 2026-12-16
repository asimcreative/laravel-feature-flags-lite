<?php

declare(strict_types=1);

namespace AsimCreative\FeatureFlags\Tests\Feature;

use AsimCreative\FeatureFlags\Http\Middleware\EnsureFeatureIsActive;
use AsimCreative\FeatureFlags\Tests\TestCase;
use Illuminate\Support\Facades\Route;

class BladeAndMiddlewareTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        $router->get('/checkout', fn () => 'new checkout')->middleware('feature:new-checkout');
        $router->get('/both', fn () => 'both')->middleware('feature:new-checkout,reports');
        $router->get('/using', fn () => 'using')->middleware(EnsureFeatureIsActive::using('reports'));
        $router->get('/home', fn () => 'home')->name('home');
    }

    public function test_blade_directive(): void
    {
        $this->configure(['flags' => ['on' => true, 'off' => false]]);

        $this->assertSame('yes', trim((string) $this->blade("@feature('on') yes @else no @endfeature")));
        $this->assertSame('no', trim((string) $this->blade("@feature('off') yes @else no @endfeature")));
        $this->assertSame('second', trim((string) $this->blade("@feature('off') first @elsefeature('on') second @endfeature")));
        $this->assertSame('hidden', trim((string) $this->blade("@unlessfeature('off') hidden @endfeature")));
    }

    public function test_blade_directive_with_a_user(): void
    {
        $ali = $this->user('ali@example.com');
        $this->configure(['flags' => ['beta' => ['users' => ['ali@example.com']]]]);

        $this->assertSame('beta', trim((string) $this->blade('@feature("beta", $user) beta @endfeature', ['user' => $ali])));
        $this->assertSame('', trim((string) $this->blade('@feature("beta", $user) beta @endfeature', ['user' => null])));
    }

    public function test_blade_directive_uses_the_signed_in_user(): void
    {
        $ali = $this->user('ali@example.com');
        $this->configure(['flags' => ['beta' => ['users' => [$ali->id]]]]);

        $this->actingAs($ali);

        $this->assertSame('beta', trim((string) $this->blade("@feature('beta') beta @endfeature")));
    }

    public function test_middleware_lets_requests_through_when_on(): void
    {
        $this->configure(['flags' => ['new-checkout' => true]]);

        $this->get('/checkout')->assertOk()->assertSee('new checkout');
    }

    public function test_middleware_aborts_with_404_when_off(): void
    {
        $this->configure(['flags' => ['new-checkout' => false]]);

        $this->get('/checkout')->assertNotFound();
    }

    public function test_middleware_checks_the_request_user(): void
    {
        $ali = $this->user('ali@example.com');
        $this->configure(['flags' => ['new-checkout' => ['users' => [$ali->id]]]]);

        $this->get('/checkout')->assertNotFound();
        $this->actingAs($ali)->get('/checkout')->assertOk();
    }

    public function test_middleware_requires_every_listed_feature(): void
    {
        $this->configure(['flags' => ['new-checkout' => true, 'reports' => false]]);

        $this->get('/both')->assertNotFound();

        $this->configure(['flags' => ['new-checkout' => true, 'reports' => true]]);

        $this->get('/both')->assertOk();
        $this->get('/using')->assertOk();
    }

    public function test_middleware_status_can_be_changed(): void
    {
        $this->configure(['middleware' => ['status' => 403, 'redirect' => null]]);

        $this->get('/checkout')->assertForbidden();
    }

    public function test_middleware_can_redirect_to_a_named_route_or_url(): void
    {
        $this->configure(['middleware' => ['status' => 404, 'redirect' => 'home']]);
        $this->get('/checkout')->assertRedirect(route('home'));

        $this->configure(['middleware' => ['status' => 404, 'redirect' => '/pricing']]);
        $this->get('/checkout')->assertRedirect(url('/pricing'));

        $this->getJson('/checkout')->assertForbidden()->assertJson(['message' => 'This feature is not available.']);
    }

    public function test_middleware_alias_is_registered(): void
    {
        $this->assertSame(EnsureFeatureIsActive::class, Route::getMiddleware()['feature'] ?? null);
    }

    public function test_has_features_trait(): void
    {
        $ali = $this->user('ali@example.com');
        $sara = $this->user('sara@example.com');
        $this->configure(['flags' => ['beta' => ['users' => [$ali->id]]]]);

        $this->assertTrue($ali->hasFeature('beta'));
        $this->assertFalse($sara->hasFeature('beta'));
        $this->assertTrue($sara->lacksFeature('beta'));
    }
}
