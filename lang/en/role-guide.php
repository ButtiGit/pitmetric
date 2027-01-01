<?php

return [
    'title' => 'Your guided path — :role',
    'roles' => [
        'owner' => ['label' => 'Owner', 'description' => 'Prepare the workspace, delegate access and check operational readiness before the first track outing.'],
        'manager' => ['label' => 'Manager', 'description' => 'Coordinate the team, race weekends, assigned work and costs.'],
        'mechanic_engineer' => ['label' => 'Mechanic / Engineer', 'description' => 'Keep the physical build, technical settings, maintenance and recorded track activity consistent.'],
        'driver' => ['label' => 'Driver', 'description' => 'Review the weekend, your recorded sessions and performance. This role has read-only access to operational records.'],
        'viewer' => ['label' => 'Viewer', 'description' => 'Follow the workspace and review operational records without modifying them.'],
    ],
    'steps' => [
        'configure_team' => ['label' => 'Configure team access', 'description' => 'Review members and invite colleagues with the appropriate role.'],
        'register_vehicle' => ['label' => 'Register a vehicle', 'description' => 'Start from the real vehicle and its identifying information.'],
        'prepare_build' => ['label' => 'Align the configuration', 'description' => 'Check the physical installations and save an aligned version of the build.'],
        'review_readiness' => ['label' => 'Check readiness', 'description' => 'Review administrative checks, alerts and backup options.'],
        'plan_weekend' => ['label' => 'Plan a weekend', 'description' => 'Set the dates, circuit, entries and schedule for the event.'],
        'assign_tasks' => ['label' => 'Coordinate team tasks', 'description' => 'Assign work, priorities and deadlines; monitor progress.'],
        'track_costs' => ['label' => 'Track costs', 'description' => 'Review expenses and link new manual costs to the correct activity.'],
        'register_components' => ['label' => 'Register components', 'description' => 'Identify physical parts, their trackers and the vehicle they are mounted on.'],
        'prepare_setup' => ['label' => 'Prepare technical setups', 'description' => 'Record the actual settings and preserve the setup used in each session.'],
        'record_maintenance' => ['label' => 'Manage maintenance', 'description' => 'Review service intervals and log work only when it has been performed.'],
        'record_session' => ['label' => 'Record track activity', 'description' => 'Check the aligned build and capture the actual session data.'],
        'review_garage' => ['label' => 'Review vehicles', 'description' => 'Inspect the vehicles and their linked technical records.'],
        'review_weekend' => ['label' => 'Review the weekend', 'description' => 'Check entries, the schedule and team tasks for the event.'],
        'review_sessions' => ['label' => 'Review sessions', 'description' => 'Inspect the recorded activity, notes and its setup context.'],
        'review_timing' => ['label' => 'Review lap times', 'description' => 'Select the correct session and compare recorded lap times.'],
        'review_telemetry' => ['label' => 'Review telemetry', 'description' => 'Inspect data already imported for the chosen session.'],
        'review_maintenance' => ['label' => 'Review maintenance status', 'description' => 'Check scheduled work and recorded service history.'],
    ],
];
