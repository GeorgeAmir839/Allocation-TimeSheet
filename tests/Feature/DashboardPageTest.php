<?php

use App\Models\TimesheetEntry;
use App\Models\User;

it('redirects guests to the login page', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

it('renders the dashboard with filter options from the stored data', function () {
    TimesheetEntry::factory()->create(['area_name' => 'Zeta Area', 'resource_name' => 'Zoe', 'project_name' => 'Zed Project', 'vsts_id' => 900, 'task_name' => 'Late task']);
    TimesheetEntry::factory()->rejected()->create(['area_name' => 'Alpha Area', 'resource_name' => 'Adam', 'project_name' => 'Alpha Project', 'vsts_id' => 100, 'task_name' => 'Early task']);

    $response = $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk();

    $response->assertViewHas('options', fn (array $options): bool => $options['areas'] === ['Alpha Area', 'Zeta Area']
        && $options['resources'] === ['Adam', 'Zoe']
        && $options['projects'] === ['Alpha Project', 'Zed Project']
        && $options['tasks'] === [
            ['value' => '100', 'label' => '100 – Early task'],
            ['value' => '900', 'label' => '900 – Late task'],
        ]);

    $response->assertViewHas('filters', fn (array $filters): bool => $filters['statuses'] === ['Approved']);
});

it('passes filters from the address bar to the page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard', ['resources' => ['Zoe'], 'statuses' => ['Approved', 'Rejected']]))
        ->assertOk()
        ->assertViewHas('filters', fn (array $filters): bool => $filters['resources'] === ['Zoe'] && $filters['statuses'] === ['Approved', 'Rejected']);
});
