<?php

namespace Biigle\Tests\Http\Controllers\Auth;

use Auth;
use Biigle\Http\Controllers\Auth\VerificationController;
use Biigle\Tests\UserTest;
use Biigle\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Session;
use Symfony\Component\Mailer\Exception\TransportException;
use TestCase;
use URL;

class ControllerTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();
        config(['biigle.email_verification' => false]);
        // enable XSRF tokens
        Session::start();
    }

    /**
     * A basic functional test example.
     *
     * @return void
     */
    public function testLoginViewRedirect()
    {
        $response = $this->get('/');
        $response->assertRedirect('/login');

        $this->be(UserTest::create());
        $response = $this->get('/');
        $response->assertStatus(200);
    }

    public function testLoginView()
    {
        $response = $this->get('/login');
        $response->assertStatus(200);
    }

    public function testLoginFail()
    {
        $this->get('login');

        // user doesn't exist
        $response = $response = $this->post('/login', [
            '_token'   => Session::token(),
            'email'    => 'test@test.com',
            'password' => 'password',
        ]);

        $this->assertNull(Auth::user());
        $response->assertRedirect('login');
    }

    public function testLoginSuccess()
    {
        $user = UserTest::create([
            'email' => 'test@test.com',
            // 'password', hashed with 4 rounds as defined in phpunit.xml
            'password' => '$2y$04$aqV2XBF34eexL9ezbQZs1eM872NWgH5MhvrmD0SC9qUbhmg9EoxJq',
        ]);
        // login_at attribute should be null after creation
        $this->assertNull($user->login_at);

        $response = $response = $this->post('/login', [
            '_token'   => Session::token(),
            'email'    => 'test@test.com',
            'password' => 'password',
        ]);

        // login_at attribute should be set after login
        $this->assertNotNull($user->fresh()->login_at);
        $this->assertSame($user->id, Auth::user()->id);
        $response->assertRedirect('/');
    }

    public function testLoginCaseInsensitive()
    {
        $user = UserTest::create([
            'email' => 'test@test.com',
            // 'password', hashed with 4 rounds as defined in phpunit.xml
            'password' => '$2y$04$aqV2XBF34eexL9ezbQZs1eM872NWgH5MhvrmD0SC9qUbhmg9EoxJq',
        ]);

        $response = $response = $this->post('/login', [
            '_token'   => Session::token(),
            'email'    => 'Test@Test.com',
            'password' => 'password',
        ]);

        $this->assertSame($user->id, Auth::user()->id);
    }

    public function testLoginWithInvalidUtf8Sequences()
    {
        $this->get('/login');
        // This test confirms that invalid UTF-8 byte sequences in the email
        // field don't cause a database error (SQLSTATE[22021])
        $user = UserTest::create([
            'email' => 'testing@example.com',
            // 'password', hashed with 4 rounds as defined in phpunit.xml
            'password' => '$2y$04$aqV2XBF34eexL9ezbQZs1eM872NWgH5MhvrmD0SC9qUbhmg9EoxJq',
        ]);

        // Email with invalid UTF-8 byte sequences (0xc0 0xa7).
        // We need to send this as raw form data, not JSON-encoded.
        $malformedEmail = "testing@example.com\xc0\xa7%2527%2522'\"";

        // Must not use postJson() here because it sanitized the invalid sequences.
        $response = $this->post('/login', [
            '_token'   => Session::token(),
            'email'    => $malformedEmail,
            'password' => 'password',
        ]);

        // Should fail authentication gracefully but not crash with database error
        $this->assertGuest();
        $response->assertRedirect('login');
    }

    public function testLogout()
    {
        $this->be(UserTest::create());
        $this->assertAuthenticated();
        $response = $this->post('/logout');
        $this->assertGuest();
    }

    public function testEmailVerificationResendIsRateLimited()
    {
        config(['biigle.email_verification' => true]);
        Notification::fake();
        $user = UserTest::create(['email_verified_at' => null]);
        $this->actingAs($user);

        $this->post(route('verification.resend'))
            ->assertRedirect('/')
            ->assertSessionHas('message', 'A fresh verification link has been sent to your email address.')
            ->assertSessionHas('messageType', 'info');

        $this->post(route('verification.resend'))
            ->assertRedirect()
            ->assertSessionHas('message', 'Verification emails are rate limited. Please wait before requesting another email.')
            ->assertSessionHas('messageType', 'danger');
    }

    public function testEmailVerificationResendFailureIsReportedAndRateLimited()
    {
        config(['biigle.email_verification' => true]);
        Notification::shouldReceive('send')->once()->andThrow(new TransportException('Mail server unavailable'));
        $user = UserTest::create(['email_verified_at' => null]);
        $this->actingAs($user);

        $this->post(route('verification.resend'))
            ->assertRedirect('/')
            ->assertSessionHas('message', 'The verification email could not be sent. Please try again later.')
            ->assertSessionHas('messageType', 'danger');

        $this->post(route('verification.resend'))
            ->assertSessionHas('message', 'Verification emails are rate limited. Please wait before requesting another email.');
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function testEmailVerificationRequiresAuthentication()
    {
        config(['biigle.email_verification' => true]);
        $user = UserTest::create(['email_verified_at' => null]);
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);

        $this->get($url)
            ->assertRedirect(route('login'));

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function testEmailVerificationIsDisabledInOfflineMode()
    {
        config(['biigle.email_verification' => true, 'biigle.offline_mode' => true]);
        $user = UserTest::create(['email_verified_at' => null]);
        $this->actingAs($user);
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);

        $this->get($url)->assertNotFound();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function testEmailVerificationResendIsDisabledInOfflineMode()
    {
        config(['biigle.email_verification' => true, 'biigle.offline_mode' => true]);
        Notification::fake();
        $user = UserTest::create(['email_verified_at' => null]);
        $this->actingAs($user);

        $this->post(route('verification.resend'))->assertNotFound();
        Notification::assertNothingSent();
    }

    public function testEmailVerificationRequiresMatchingAuthenticatedUser()
    {
        config(['biigle.email_verification' => true]);
        $user = UserTest::create(['email_verified_at' => null]);
        $this->actingAs(UserTest::create());

        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);

        $this->get($url)->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function testEmailVerificationWhileAuthenticatedShowsAllOutcomes()
    {
        config(['biigle.email_verification' => true]);
        $user = UserTest::create(['email_verified_at' => null]);
        $this->actingAs($user);

        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);

        $this->get($url)
            ->assertRedirect(route('home'))
            ->assertSessionHas('message', 'Your email address has been verified.')
            ->assertSessionHas('messageType', 'success');
        $this->get('/')
            ->assertSee('Your email address has been verified.');

        $this->get($url)
            ->assertRedirect(route('home'))
            ->assertSessionHas('message', 'Your email address has already been verified.')
            ->assertSessionHas('messageType', 'info');
        $this->get('/')
            ->assertSee('Your email address has already been verified.');

        $expiredUrl = URL::temporarySignedRoute('verification.verify', now()->subMinute(), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);

        $this->get($expiredUrl)
            ->assertRedirect(route('home'))
            ->assertSessionHas('message', 'The verification link is invalid or has expired. Please request a new verification email from your dashboard.')
            ->assertSessionHas('messageType', 'danger');

        $invalidUrl = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);
        $invalidUrl = str_replace('signature=', 'signature=invalid', $invalidUrl);

        $this->get($invalidUrl)
            ->assertRedirect(route('home'))
            ->assertSessionHas('message', 'The verification link is invalid or has expired. Please request a new verification email from your dashboard.')
            ->assertSessionHas('messageType', 'danger');

        $invalidIdUrl = str_replace("/{$user->id}/", '/'.($user->id + 1).'/', $url);
        $this->get($invalidIdUrl)
            ->assertRedirect(route('home'))
            ->assertSessionHas('message', 'The verification link is invalid or has expired. Please request a new verification email from your dashboard.')
            ->assertSessionHas('messageType', 'danger');
    }

    public function testEmailVerificationRejectsLinkAfterEmailChangesDuringRequest()
    {
        config(['biigle.email_verification' => true]);
        $user = UserTest::create(['email' => 'old@example.com', 'email_verified_at' => null]);
        $staleUser = clone $user;
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);

        $user->email = 'new@example.com';
        $user->save();

        $request = Request::create($url);
        $route = app('router')->getRoutes()->match($request);
        $request->setRouteResolver(fn () => $route);
        $request->setUserResolver(fn () => $staleUser);

        app(VerificationController::class)->verify($request);

        $this->assertNull($user->fresh()->email_verified_at);
    }
}
