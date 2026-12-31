<?php

namespace App\Services;

use App\Models\User;

/**
 * @phpstan-type NavigationItem array{route: string, patterns: list<string>, label: string, icon: string, contextual: bool, allowed: bool}
 * @phpstan-type NavigationSection array{key: string, label: string, icon: string, items: list<NavigationItem>}
 */
final class WorkspaceNavigation
{
    public function __construct(private readonly WorkspaceContext $context) {}

    /** @return list<NavigationSection> */
    public function sections(User $user): array
    {
        $it = app()->getLocale() === 'it';
        $operational = $user->hasDatabaseAccess() || $user->can('manage-updates');
        $manage = $user->hasManagerAccess() || $user->can('manage-updates');

        return [
            $this->section('track', $it ? 'Pista e gare' : 'Track & races', 'calendar-days', [
                $this->item('events.index', __('demo.nav.events'), 'calendar-days'),
                $this->item('sessions.index', __('demo.nav.sessions'), 'flag'),
                $this->item('circuits.index', __('demo.nav.circuits'), 'map'),
                $this->item('championships.index', __('championship.title'), 'flag', $operational),
                $this->item('tasks.index', __('tasks.title'), 'clipboard-document-check', $operational),
                $this->item('pit-mode.index', 'Pit Mode', 'bolt', $operational && $user->can('team-write'), contextual: false),
                $this->item('follow-ups.index', $it ? 'Avvisi' : 'Alerts', 'bell-alert', $operational, contextual: false),
            ]),
            $this->section('garage', $it ? 'Garage e tecnica' : 'Garage & technical', 'truck', [
                $this->item('garage.index', __('demo.nav.garage'), 'truck'),
                $this->item('components.index', __('demo.nav.components'), 'wrench-screwdriver', patterns: ['components.*', 'component-installations.*']),
                $this->item('configurations.index', __('demo.nav.configurations'), 'squares-2x2'),
                $this->item('setups.index', $it ? 'Setup tecnici' : 'Technical setups', 'adjustments-horizontal'),
                $this->item('maintenance.index', __('demo.nav.maintenance'), 'clipboard-document-check'),
            ]),
            $this->section('analysis', $it ? 'Analisi e dati' : 'Data & analysis', 'chart-bar', [
                $this->item('timing.index', $it ? 'Tempi' : 'Timing', 'clock', $operational),
                $this->item('telemetry.index', $it ? 'Telemetria' : 'Telemetry', 'signal', $operational),
                $this->item('insights.index', $it ? 'Report e analisi' : 'Reports & analysis', 'chart-bar', $manage),
            ]),
            $this->section('organisation', $it ? 'Organizzazione' : 'Organisation', 'folder', [
                $this->item('calendar.index', $it ? 'Calendario' : 'Calendar', 'calendar-days', $operational),
                $this->item('contracts.index', __('contracts.title'), 'document-text', $operational && $this->context->isContractsReady()),
                $this->item('expenses.index', __('demo.nav.expenses'), 'banknotes'),
                $this->item('team.index', 'Team', 'users', $manage),
                $this->item('control-center.index', 'Control Center', 'shield-check', $manage && $user->can('team-manage')),
            ]),
        ];
    }

    /** @return list<array{route: string, dialog: string, label: string, icon: string}> */
    public function mobileActions(User $user): array
    {
        if ((! $user->hasDatabaseAccess() && ! $user->can('manage-updates')) || ! $user->can('team-write')) {
            return [];
        }

        $actions = [];
        if ($this->context->isTechnicalSetupReady()) {
            $actions[] = ['route' => 'sessions.index', 'dialog' => 'record-session', 'label' => __('mobile-actions.record_session'), 'icon' => 'flag'];
        }
        if ($this->context->isEventsReady()) {
            $actions[] = ['route' => 'events.index', 'dialog' => 'create-event', 'label' => __('mobile-actions.new_weekend'), 'icon' => 'calendar-days'];
        }
        if ($this->context->isReady()) {
            $actions[] = ['route' => 'garage.index', 'dialog' => 'create-vehicle', 'label' => __('mobile-actions.add_vehicle'), 'icon' => 'truck'];
        }
        if ($this->context->isCoreReady()) {
            $actions[] = ['route' => 'components.index', 'dialog' => 'create-component', 'label' => __('mobile-actions.add_component'), 'icon' => 'wrench-screwdriver'];
            $actions[] = ['route' => 'expenses.index', 'dialog' => 'create-expense', 'label' => __('mobile-actions.add_expense'), 'icon' => 'banknotes'];
        }

        return $actions;
    }

    /**
     * @param  list<NavigationItem>  $items
     * @return NavigationSection
     */
    private function section(string $key, string $label, string $icon, array $items): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'icon' => $icon,
            'items' => array_values(array_filter($items, static fn (array $item): bool => $item['allowed'])),
        ];
    }

    /**
     * @param  list<string>|null  $patterns
     * @return NavigationItem
     */
    private function item(string $route, string $label, string $icon, bool $allowed = true, ?array $patterns = null, bool $contextual = true): array
    {
        return [
            'route' => $route,
            'patterns' => $patterns ?? [explode('.', $route, 2)[0].'.*'],
            'label' => $label,
            'icon' => $icon,
            'contextual' => $contextual,
            'allowed' => $allowed,
        ];
    }
}
