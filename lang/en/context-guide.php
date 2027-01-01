<?php

return [
    'title' => 'How to use this page',
    'write' => 'For editors of operational records',
    'manage' => 'For team owners and managers',
    'read_only' => 'Your current team role is read-only. You can review operational records, but a member with editing permissions must make changes.',
    'demo' => 'You are in the demo. These instructions describe the persistent workspace; demo actions do not create real team records.',
    'pages' => [
        'dashboard' => [
            'steps' => [
                'Check the suggested next action and the readiness checklist before opening a module.',
                'Read the guided path for your current role; the checklist reflects real workspace records.',
            ],
            'write' => 'Complete a missing operational step in its linked section, then return to the dashboard to check progress.',
        ],
        'garage' => [
            'steps' => [
                'Filter the vehicle list by name or status and open the correct vehicle.',
                'Use its linked components, configurations and sessions to review the technical history.',
            ],
            'write' => 'Use Add vehicle to register a physical vehicle; install its components separately.',
        ],
        'components' => [
            'steps' => [
                'Look for the physical part by name or serial number.',
                'Check its active installation, tracked usage and service history before selecting it.',
            ],
            'write' => 'Register the component and its usage trackers, then record its actual installation on the correct vehicle.',
        ],
        'configurations' => [
            'steps' => [
                'Select the vehicle and configuration.',
                'Compare the latest version with the physical installation and consult earlier versions when reviewing history.',
            ],
            'write' => 'Create a new version after changing physical parts; do not overwrite historical configurations.',
        ],
        'setups' => [
            'steps' => [
                'Select the correct vehicle and setup profile.',
                'Compare saved settings and use session snapshots to review the exact settings used on track.',
            ],
            'write' => 'Create or duplicate a setup profile, enter the actual adjustments and select it when recording the session.',
        ],
        'circuits' => [
            'steps' => [
                'Find the circuit and inspect its layout list.',
                'Check that the layout and its length match the track used by the session.',
            ],
            'write' => 'Add the missing circuit or layout before recording track activity; use verified length values.',
        ],
        'events' => [
            'steps' => [
                'Open the correct race weekend by date and status.',
                'Review its entries, schedule, tasks, notes and linked session records.',
            ],
            'write' => 'Create the event, add entries and organise the schedule and work before recording sessions.',
        ],
        'sessions' => [
            'steps' => [
                'Filter sessions by vehicle, type or date order.',
                'Open the correct session to review its configuration, setup, weather, timings and usage.',
            ],
            'write' => 'Choose the actual vehicle, layout and aligned configuration; check the session data before finalizing.',
        ],
        'maintenance' => [
            'steps' => [
                'Review service intervals and any overdue or upcoming work.',
                'Check the relevant component tracker and previously recorded work before planning an intervention.',
            ],
            'write' => 'Create the work order or record the completed intervention against the correct tracker; only record work that actually happened.',
        ],
        'expenses' => [
            'steps' => [
                'Filter expenses by category and search their descriptions.',
                'Check the linked event or operational record and distinguish the filtered list from workspace totals.',
            ],
            'write' => 'Record manual expenses with the actual amount, date and category; avoid duplicating automatically generated costs.',
        ],
        'timing' => [
            'steps' => [
                'Choose a recorded session and review its lap list.',
                'Compare the best and individual lap times in the same operational context.',
            ],
            'write' => 'Add a manual lap time only to the correct recorded session; verify the time format before saving.',
        ],
        'telemetry' => [
            'steps' => [
                'Select the session, vehicle or driver to narrow the imported data.',
                'Choose available imports to review timing and compare recorded channels.',
            ],
            'write' => 'Import the supported acquisition file against the correct session; check the imported data before comparing it.',
        ],
        'team' => [
            'steps' => [
                'Review the selected team and your active role.',
                'Switch only to a team of which you are an active member; the operational lists follow that selection.',
            ],
            'manage' => 'Invite colleagues with the minimum role they need; review or revoke pending invitations from the Team page.',
        ],
        'insights' => [
            'steps' => [
                'Set the report date range or select the relevant weekend.',
                'Interpret the totals and comparisons using the underlying completed sessions and costs.',
            ],
        ],
        'control_center' => [
            'steps' => [
                'Review readiness checks and workspace alerts.',
                'Use the audit filters to trace a change; private documents are tied to the current workspace.',
            ],
            'manage' => 'Export a workspace backup before planned maintenance or migration. Import only into an intentionally empty workspace.',
        ],
        'tasks' => [
            'steps' => [
                'Use the status and event filters to find work that needs attention.',
                'Check the assignee, deadline and linked event before coordinating with the team.',
            ],
            'write' => 'Create or update a task for the correct event; mark it done only once the work is complete.',
        ],
        'pit_mode' => [
            'steps' => [
                'Verify the active vehicle, event and session context before starting trackside work.',
                'Review the active session and the recorded pressure or note information.',
            ],
            'write' => 'Use the trackside actions to capture actual laps, pressures and notes; review the summary before ending the session.',
        ],
        'follow_ups' => [
            'steps' => [
                'Review unresolved follow-up items and open their linked record.',
                'Decide whether each item still needs work based on the actual operational state.',
            ],
            'write' => 'Complete a follow-up only after resolving the underlying item.',
        ],
        'championships' => [
            'steps' => [
                'Open the championship and review its rounds and participants.',
                'Check the scoring rules and results before interpreting the standings.',
            ],
            'write' => 'Configure rounds and scoring, or preview an import before confirming its results.',
        ],
        'contracts' => [
            'steps' => [
                'Open the relevant season contract and check its dates and status.',
                'Review the linked event participation and recorded extensions.',
            ],
            'write' => 'Link the correct participation or record a confirmed extension rather than rewriting the historical terms.',
        ],
        'calendar' => [
            'steps' => [
                'Select a day or month to inspect your personal agenda.',
                'Open an entry to review its dates, local time and notes. You can add or edit your own entries.',
            ],
        ],
        'profile' => [
            'steps' => [
                'Review your account name and email address.',
                'If you change your email, complete verification again when requested.',
            ],
        ],
        'appearance' => [
            'steps' => [
                'Select the available appearance option and preview readability.',
                'Appearance preferences change the interface, not the team records.',
            ],
        ],
        'security' => [
            'steps' => [
                'Review your account authentication settings.',
                'Keep recovery codes private and check that you can access your verification method before changing it.',
            ],
        ],
        'studio_updates' => [
            'steps' => [
                'Review the existing update list and its publication status.',
                'Preview the content, language and attached media before publishing a new update.',
            ],
        ],
        'user_admin' => [
            'steps' => [
                'Search for the intended account and verify its identity.',
                'Review the account access settings before making or confirming a change.',
            ],
        ],
        'newsletter' => [
            'steps' => [
                'Review the newsletter subscription status.',
                'Save your email preference; it does not change operational workspace alerts.',
            ],
        ],
    ],
];
