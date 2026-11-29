<?php

namespace Biigle\Enums;

use Biigle\LabelTree;
use Biigle\User;
use Biigle\Volume;
use Illuminate\Database\Query\Builder;

enum ExportType: int
{
    case VOLUMES = 1;
    case LABEL_TREES = 2;
    case USERS = 3;

    public static function fromRoute(string $type): ?self
    {
        return match ($type) {
            'volumes' => self::VOLUMES,
            'label-trees' => self::LABEL_TREES,
            'users' => self::USERS,
            default => null,
        };
    }

    public function configName(): string
    {
        return match ($this) {
            self::VOLUMES => 'volumes',
            self::LABEL_TREES => 'labelTrees',
            self::USERS => 'users',
        };
    }

    public function query(): Builder
    {
        return match ($this) {
            self::VOLUMES => Volume::getQuery(),
            self::LABEL_TREES => LabelTree::getQuery(),
            self::USERS => User::getQuery(),
        };
    }

    public function name(): string
    {
        return match ($this) {
            self::VOLUMES => 'Volume',
            self::LABEL_TREES => 'Label tree',
            self::USERS => 'User',
        };
    }

    public function filename(): string
    {
        return match ($this) {
            self::VOLUMES => 'biigle_volume_export.zip',
            self::LABEL_TREES => 'biigle_label_tree_export.zip',
            self::USERS => 'biigle_user_export.zip',
        };
    }
}
