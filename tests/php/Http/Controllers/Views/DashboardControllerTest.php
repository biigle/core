<?php

namespace Biigle\Tests\Http\Controllers\Views;

use Biigle\Enums\Role;
use Biigle\Http\Controllers\Views\DashboardController;
use Biigle\Image;
use Biigle\Tests\ImageAnnotationLabelTest;
use Biigle\Tests\ImageAnnotationTest;
use Biigle\Tests\ImageTest;
use Biigle\Tests\ProjectTest;
use Biigle\Tests\UserTest;
use Biigle\Tests\VideoAnnotationLabelTest;
use Biigle\Tests\VolumeTest;
use Biigle\Video;
use Biigle\Volume;
use Illuminate\Support\Facades\View;
use TestCase;

class DashboardControllerTest extends TestCase
{
    public function testDashboard()
    {
        $this->get('/')->assertRedirect('login');
        $user = UserTest::create();
        $this->actingAs($user)->get('/')->assertSee('Signed in as');
    }

    public function testDashboardShowsEmailVerificationNotice()
    {
        config(['biigle.email_verification' => true]);
        $user = UserTest::create([
            'role' => Role::GUEST,
            'email_verified_at' => null,
        ]);

        $this->actingAs($user)->get('/')
            ->assertOk()
            ->assertSee('Please verify your email address to unlock all features.')
            ->assertSee($user->email)
            ->assertSee(route('settings-account'))
            ->assertSee(route('verification.resend'));
    }

    public function testDashboardShowsEmailVerificationNoticeForUnverifiedEditor()
    {
        config(['biigle.email_verification' => true]);
        $user = UserTest::create([
            'role' => Role::EDITOR,
            'email_verified_at' => null,
        ]);

        $this->actingAs($user)->get('/')
            ->assertOk()
            ->assertSee('Please verify your email address')
            ->assertDontSee('to unlock all features')
            ->assertSee(route('verification.resend'));
    }

    public function testRouteAccessDependsOnRoleInsteadOfRegistrationStatus()
    {
        config([
            'biigle.email_verification' => true,
            'biigle.user_registration_confirmation' => true,
        ]);

        $this->get('settings/profile')->assertRedirect('login');

        foreach ([Role::GUEST, Role::EDITOR, Role::ADMIN] as $role) {
            $user = UserTest::create([
                'role' => $role,
                'email_verified_at' => null,
                'registration_approved_at' => null,
            ]);

            $this->actingAs($user)->get('settings/profile')->assertOk();
            $this->get('admin/users')->assertStatus($role === Role::ADMIN ? 200 : 403);
        }
    }

    public function testDashboardShowsAdminConfirmationNoticeAfterVerification()
    {
        config([
            'biigle.email_verification' => true,
            'biigle.user_registration_confirmation' => true,
        ]);
        $user = UserTest::create([
            'role' => Role::GUEST,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user)->get('/')
            ->assertOk()
            ->assertSee('You will be able to create new projects')
            ->assertDontSee('Please verify your email address');
    }

    public function testDashboardHidesAdminConfirmationNoticeAfterApproval()
    {
        config([
            'biigle.email_verification' => true,
            'biigle.user_registration_confirmation' => true,
        ]);
        $user = UserTest::create([
            'role' => Role::GUEST,
            'email_verified_at' => null,
            'registration_approved_at' => now(),
        ]);

        $this->actingAs($user)->get('/')
            ->assertOk()
            ->assertSee('Please verify your email address')
            ->assertDontSee('You will be able to create new projects')
            ->assertSee(route('verification.resend'));
    }

    public function testDashboardShowsBothRegistrationNoticesInOrder()
    {
        config([
            'biigle.email_verification' => true,
            'biigle.user_registration_confirmation' => true,
        ]);
        $user = UserTest::create([
            'role' => Role::GUEST,
            'email_verified_at' => null,
        ]);

        $this->actingAs($user)->get('/')
            ->assertOk()
            ->assertSeeInOrder([
                'You will be able to create new projects',
                'Please verify your email address',
            ]);
    }

    public function testLandingPage()
    {
        View::getFinder()->addLocation(__DIR__.'/templates');
        $this->get('/')->assertSee('Landing Page');
        $user = UserTest::create();
        $this->actingAs($user)->get('/')
            ->assertSee('Signed in as')
            ->assertDontSee('Landing Page');
    }

    public function testDashboardProjectVolumePreview()
    {
        $user = UserTest::create();
        $project = ProjectTest::create(['creator_id' => $user->id]);

        for ($i = 1; $i <= 5; $i++) {
            $volume = VolumeTest::create([
                'name' => "preview-volume-{$i}",
                'created_at' => "2022-01-0{$i} 00:00:00",
            ]);
            $project->addVolumeId($volume->id);
        }

        $this->actingAs($user)->get('/')
            ->assertSeeInOrder([
                'preview-volume-5',
                'preview-volume-4',
                'preview-volume-3',
                'preview-volume-2',
            ])
            ->assertDontSee('preview-volume-1');
    }

    public function testVolumeActivityItems()
    {
        $controller = new DashboardController;
        $user = UserTest::create();

        $items = $controller->volumesActivityItems($user, 1);
        $this->assertEmpty($items);

        $v = VolumeTest::create(['creator_id' => $user->id]);
        VolumeTest::create(['creator_id' => $user->id]);
        VolumeTest::create(['creator_id' => $user->id]);
        $items = $controller->volumesActivityItems($user, 1);
        $this->assertCount(1, $items);
        $this->assertArrayHasKey('item', $items[0]);
        $this->assertArrayHasKey('created_at', $items[0]);
        $this->assertArrayHasKey('include', $items[0]);
        $this->assertInstanceOf(Volume::class, $items[0]['item']);

        $items = $controller->volumesActivityItems($user, 3);
        $this->assertCount(3, $items);

        $v->created_at = $v->created_at->subDay();
        $v->save();
        $items = $controller->volumesActivityItems($user, 3, $v->created_at);
        $this->assertCount(2, $items);
    }

    public function testAnnotationsActivityItems()
    {
        $controller = new DashboardController;
        $user = UserTest::create();

        $items = $controller->annotationsActivityItems($user, 1);
        $this->assertEmpty($items);

        $a = ImageAnnotationLabelTest::create(['user_id' => $user->id]);
        ImageAnnotationLabelTest::create(['user_id' => $user->id]);
        ImageAnnotationLabelTest::create(['user_id' => $user->id]);
        $items = $controller->annotationsActivityItems($user, 1);
        $this->assertCount(1, $items);
        $this->assertArrayHasKey('item', $items[0]);
        $this->assertArrayHasKey('created_at', $items[0]);
        $this->assertArrayHasKey('include', $items[0]);
        $this->assertInstanceOf(Image::class, $items[0]['item']);

        $items = $controller->annotationsActivityItems($user, 3);
        $this->assertCount(3, $items);

        $a->created_at = $a->created_at->subDay();
        $a->save();
        $items = $controller->annotationsActivityItems($user, 3, $a->created_at);
        $this->assertCount(2, $items);

        ImageAnnotationLabelTest::create([
            'user_id' => $user->id,
            'annotation_id' => $a->annotation_id,
        ]);

        $items = $controller->annotationsActivityItems($user, 3);
        $this->assertCount(3, $items);
    }

    public function testAnnotationsActivityItemsManyLabelsOfSameImage()
    {
        $controller = new DashboardController;
        $user = UserTest::create();

        // Many annotation labels of the same image must count as a single activity
        // item and must not crowd out the other images of the scanned annotation
        // labels.
        $old = ImageAnnotationLabelTest::create([
            'user_id' => $user->id,
            'created_at' => '2022-01-01 00:00:00',
        ]);

        $image = ImageTest::create();
        for ($i = 0; $i < 3; $i++) {
            ImageAnnotationLabelTest::create([
                'user_id' => $user->id,
                'annotation_id' => ImageAnnotationTest::create(['image_id' => $image->id])->id,
                'created_at' => '2022-01-02 00:00:00',
            ]);
        }

        $items = $controller->annotationsActivityItems($user, 2);
        $this->assertCount(2, $items);
        $this->assertSame($image->id, $items[0]['item']->id);
        $this->assertSame($old->annotation->image_id, $items[1]['item']->id);
    }

    public function testVideosActivityItems()
    {
        $controller = new DashboardController;
        $user = UserTest::create();

        $items = $controller->videosActivityItems($user, 1);
        $this->assertEmpty($items);

        $a = VideoAnnotationLabelTest::create(['user_id' => $user->id]);
        VideoAnnotationLabelTest::create(['user_id' => $user->id]);
        VideoAnnotationLabelTest::create(['user_id' => $user->id]);
        $items = $controller->videosActivityItems($user, 1);
        $this->assertCount(1, $items);
        $this->assertArrayHasKey('item', $items[0]);
        $this->assertArrayHasKey('created_at', $items[0]);
        $this->assertArrayHasKey('include', $items[0]);
        $this->assertInstanceOf(Video::class, $items[0]['item']);

        $items = $controller->videosActivityItems($user, 3);
        $this->assertCount(3, $items);

        $a->created_at = $a->created_at->subDay();
        $a->save();
        $items = $controller->videosActivityItems($user, 3, $a->created_at);
        $this->assertCount(2, $items);

        VideoAnnotationLabelTest::create([
            'user_id' => $user->id,
            'annotation_id' => $a->annotation_id,
        ]);

        $items = $controller->videosActivityItems($user, 3);
        $this->assertCount(3, $items);
    }
}
