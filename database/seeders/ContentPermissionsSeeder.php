<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class ContentPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = collect([
            'content.sources.manage' => 'Manage content source records',
            'content.sources.review' => 'Review and approve content rights',
            'content.questions.manage' => 'Create and submit question drafts',
            'content.questions.review' => 'Verify answers and publish questions',
            'billing.catalog.manage' => 'Manage draft and published plans, prices, and feature access',
            'ai.usage.view' => 'View AI provider usage and token totals',
            'ai.credits.adjust' => 'Adjust learner AI credit balances with an audit reason',
            'mock.blueprints.manage' => 'Create and publish mock exam blueprints',
            'audit.logs.view' => 'View and export security audit records',
            'platform.alerts.view' => 'View platform operational alerts',
            'staff.access' => 'View scoped staff access',
            'staff.manage' => 'Assign and revoke scoped staff roles',
        ])->mapWithKeys(fn (string $label, string $key): array => [
            $key => Permission::query()->updateOrCreate(['key' => $key], ['label' => $label]),
        ]);

        $editor = Role::query()->updateOrCreate(
            ['name' => 'content_editor'],
            ['label' => 'Content editor', 'is_system' => true],
        );
        $editor->permissions()->syncWithoutDetaching($permissions->only([
            'content.sources.manage',
            'content.questions.manage',
        ])->pluck('id'));

        $reviewer = Role::query()->updateOrCreate(
            ['name' => 'content_reviewer'],
            ['label' => 'Content reviewer', 'is_system' => true],
        );
        $reviewer->permissions()->syncWithoutDetaching($permissions->only([
            'content.sources.review',
            'content.questions.review',
        ])->pluck('id'));

        $administrator = Role::query()->updateOrCreate(
            ['name' => 'administrator'],
            ['label' => 'Administrator', 'is_system' => true],
        );
        $administrator->permissions()->syncWithoutDetaching($permissions->pluck('id'));
    }
}
