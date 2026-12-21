<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('operational composite indexes support the targeted query plans and are reversible', function () {
    $indexes = [
        ['component_usage_entries', 'pm_usage_tracker_date_value_idx', ['component_tracker_id', 'occurred_at', 'value'], 'select sum(value) from component_usage_entries where component_tracker_id = ? and occurred_at > ?', [1, '2026-10-31 09:00:00']],
        ['components', 'pm_components_workspace_name_idx', ['workspace_id', 'deleted_at', 'name'], 'select * from components where workspace_id = ? and deleted_at is null order by name', [1]],
        ['maintenance_schedules', 'pm_schedules_workspace_active_name_idx', ['workspace_id', 'is_active', 'name'], 'select * from maintenance_schedules where workspace_id = ? and is_active = ? order by name', [1, true]],
        ['track_sessions', 'pm_sessions_workspace_status_date_idx', ['workspace_id', 'status', 'started_at'], 'select * from track_sessions where workspace_id = ? and status = ? and started_at >= ? order by started_at', [1, 'finalized', '2026-10-01']],
    ];

    foreach ($indexes as [$table, $name, $columns, $sql, $bindings]) {
        $index = collect(Schema::getIndexes($table))->firstWhere('name', $name);
        expect($index['columns'])->toBe($columns);

        if (DB::getDriverName() === 'sqlite') {
            $plan = collect(DB::select('EXPLAIN QUERY PLAN '.$sql, $bindings))->pluck('detail')->implode(' ');
            expect($plan)->toContain($name)->not->toContain('TEMP B-TREE');
        }
    }

    $migration = require database_path('migrations/2026_12_21_130000_add_operational_query_indexes.php');
    $migration->down();
    try {
        foreach ($indexes as [$table, $name]) {
            expect(collect(Schema::getIndexes($table))->pluck('name'))->not->toContain($name);
        }
    } finally {
        $migration->up();
    }

    foreach ($indexes as [$table, $name, $columns]) {
        expect(collect(Schema::getIndexes($table))->firstWhere('name', $name)['columns'])->toBe($columns);
    }
});

test('redundant operational indexes are removed while their covering indexes remain reversible', function () {
    $indexes = [
        ['maintenance_schedules', 'maintenance_schedules_workspace_id_is_active_index', 'pm_schedules_workspace_active_name_idx'],
        ['track_sessions', 'track_sessions_workspace_id_status_index', 'pm_sessions_workspace_status_date_idx'],
    ];

    foreach ($indexes as [$table, $redundant, $covering]) {
        $names = collect(Schema::getIndexes($table))->pluck('name');
        expect($names)->not->toContain($redundant)->toContain($covering);
    }

    $migration = require database_path('migrations/2026_12_21_140000_remove_redundant_operational_indexes.php');
    $migration->down();
    try {
        foreach ($indexes as [$table, $redundant, $covering]) {
            expect(collect(Schema::getIndexes($table))->pluck('name'))->toContain($redundant, $covering);
        }
    } finally {
        $migration->up();
    }

    foreach ($indexes as [$table, $redundant, $covering]) {
        expect(collect(Schema::getIndexes($table))->pluck('name'))->not->toContain($redundant)->toContain($covering);
    }
});
