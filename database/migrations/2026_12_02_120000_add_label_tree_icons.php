<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds icons to existing label trees and ensures icons are unique per name.
 *
 * Existing trees receive an available configured icon before the composite
 * unique index is added. This lets users distinguish trees that share a name
 * and prevents future duplicate name/icon pairs.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('label_trees', function (Blueprint $table) {
            $table->string('icon_name')->nullable();
        });

        $usedIcons = [];
        $icons = config('label-trees.icons');

        foreach (DB::table('label_trees')->orderBy('id')->get(['id', 'name']) as $tree) {
            $availableIcons = array_values(array_diff($icons, $usedIcons[$tree->name] ?? []));

            if (count($availableIcons) === 0) {
                throw new RuntimeException("No unused label tree icons remain for '{$tree->name}'.");
            }

            $icon = $availableIcons[array_rand($availableIcons)];
            $usedIcons[$tree->name][] = $icon;

            DB::table('label_trees')->where('id', $tree->id)->update(['icon_name' => $icon]);
        }

        Schema::table('label_trees', function (Blueprint $table) {
            $table->unique(['icon_name', 'name']);
        });
    }

    public function down(): void
    {
        Schema::table('label_trees', function (Blueprint $table) {
            $table->dropUnique(['icon_name', 'name']);
            $table->dropColumn('icon_name');
        });
    }
};
