<?php

namespace Biigle\Tests\Http\Controllers\Views\Projects;

use Biigle\Enums\Role;
use Biigle\Tests\LabelTreeTest;
use Biigle\Tests\ProjectTest;
use Biigle\Tests\UserTest;
use Cache;
use TestCase;

class ProjectLabelTreeControllerTest extends TestCase
{
    public function testShow()
    {
        $project = ProjectTest::create();
        $id = $project->id;
        $user = UserTest::create();

        $this->get("projects/{$id}/label-trees")->assertStatus(302);

        $this->be($user);
        $this->get("projects/{$id}/label-trees")->assertStatus(403);

        $project->addUserId($user->id, Role::EDITOR);
        $tree = LabelTreeTest::create();
        $project->labelTrees()->attach($tree->id);
        Cache::flush();
        $this->get("projects/{$id}/label-trees")
            ->assertStatus(200)
            ->assertViewHas('labelTrees', fn ($trees) => $trees->contains(fn ($item) => $item->id === $tree->id && $item->icon_name === $tree->icon_name));

        // doesn't exist
        $this->get('projects/-1/label-trees')->assertStatus(404);
    }
}
