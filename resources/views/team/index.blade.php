<x-layouts::app :title="__('Team')">
    @php
        $modalOld = static fn (string $key, mixed $default = null): mixed => old('_pm_dialog') === 'invite-member' ? old($key, $default) : $default;
    @endphp
    @php
        $it = app()->getLocale() === 'it';
        $roleLabels = [
            'owner' => $it ? 'Proprietario' : 'Owner',
            'manager' => 'Manager',
            'mechanic_engineer' => $it ? 'Meccanico / Ingegnere' : 'Mechanic / Engineer',
            'driver' => $it ? 'Pilota' : 'Driver',
            'viewer' => $it ? 'Solo lettura' : 'Viewer',
        ];
        $statusLabels = [
            'active' => $it ? 'Attivo' : 'Active',
            'suspended' => $it ? 'Sospeso' : 'Suspended',
        ];
    @endphp

    <div class="pitmetric-app min-h-full w-full bg-pm-page px-4 py-5 sm:px-6 lg:px-8 lg:py-7">
        <div class="mx-auto w-full max-w-[1360px] space-y-5">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div><x-pitmetric.page-header :title="$it ? 'Team e accessi' : 'Team and access'" :description="$it ? 'Gestisci i team, invita collaboratori e assegna i permessi.' : 'Manage teams, invite collaborators and assign permissions.'" /></div>
                <div class="flex flex-wrap gap-2">
                    <x-crud-modal id="create-team" permission="team-view" :title="$it ? 'Nuovo team' : 'New team'" :description="$it ? 'Crea un ambiente separato. Diventerai owner del nuovo team.' : 'Create a separate workspace. You will become its owner.'" :trigger="$it ? '+ Team' : '+ Team'">
                        <form method="POST" action="{{ route('team.store') }}" class="grid gap-4">@csrf<label class="grid gap-2"><span class="pm-label">{{ $it ? 'Nome team' : 'Team name' }}</span><input class="pm-input" name="name" required maxlength="120" placeholder="Butti Racing"></label><div class="flex justify-end"><button class="pm-race-button" type="submit">{{ $it ? 'Crea e seleziona' : 'Create and select' }}</button></div></form>
                    </x-crud-modal>
                    @if ($canManage)
                        <x-crud-modal id="invite-member" :title="$it ? 'Invita una persona' : 'Invite someone'" :description="$it ? 'Scegli email e ruolo; il link dura 7 giorni.' : 'Choose email and role; the link lasts 7 days.'" :trigger="$it ? '+ Invito' : '+ Invite'" trigger-class="pm-ghost-button">
                            <form method="POST" action="{{ route('team.invitations.store') }}" class="grid gap-4 sm:grid-cols-2">@csrf<label class="grid gap-2"><span class="pm-label">Email</span><input class="pm-input" name="email" type="email" required maxlength="255" value="{{ $modalOld('email') }}"></label><label class="grid gap-2"><span class="pm-label">{{ $it ? 'Ruolo' : 'Role' }}</span><select class="pm-input" name="role" required>@foreach (\App\Models\WorkspaceMembership::INVITABLE_ROLES as $role)<option value="{{ $role }}" @selected($modalOld('role', 'mechanic_engineer') === $role)>{{ $roleLabels[$role] }}</option>@endforeach</select></label><div class="sm:col-span-2 flex justify-end"><button class="pm-race-button" type="submit">{{ $it ? 'Crea invito' : 'Create invite' }}</button></div></form>
                        </x-crud-modal>
                    @endif
                </div>
            </div>

            @if (session('status'))<div class="rounded-xl border border-pm-success/25 bg-pm-success-subtle px-4 py-3 text-sm font-semibold text-pm-success">{{ session('status') }}</div>@endif
            @if (session('invite_url'))<div class="rounded-xl border border-pm-accent/30 bg-pm-accent/10 p-4"><p class="text-sm font-bold text-pm-text">{{ $it ? 'Link invito creato' : 'Invitation link created' }}</p><p class="mt-1 text-xs text-pm-text-secondary">{{ $it ? 'Condividilo con la persona invitata. Scade dopo 7 giorni.' : 'Share it with the invited person. It expires after 7 days.' }}</p><input class="pm-input mt-3 w-full font-mono text-xs" readonly value="{{ session('invite_url') }}" onclick="this.select()"></div>@endif
            @if ($errors->any())<div class="rounded-xl border border-pm-danger/30 bg-pm-danger-subtle p-4 text-sm text-pm-danger"><ul class="list-disc space-y-1 pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

            <section class="pm-panel p-5 sm:p-6">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div><p class="text-[11px] font-bold uppercase tracking-[0.12em] text-pm-muted">{{ $it ? 'Team corrente' : 'Current team' }}</p><h2 class="mt-2 text-2xl font-black text-pm-text">{{ $workspace->name }}</h2><div class="mt-2 flex flex-wrap gap-2"><x-pitmetric.status-badge :label="$roleLabels[$currentRole] ?? $currentRole" variant="success" /><span class="rounded-full border border-pm-border bg-pm-subtle px-2.5 py-1 text-xs text-pm-muted">{{ $members->count() }} {{ $it ? 'membri' : 'members' }}</span></div></div>
<x-pitmetric.record-editor id="edit-team" :title="$it ? 'Modifica team' : 'Edit team'" :action="route('team.update')" permission="team-manage">
<label class="grid gap-2"><span class="pm-label">{{ $it ? 'Nome team' : 'Team name' }}</span><input class="pm-input" name="name" type="text" value="{{ $workspace->name }}" required maxlength="120"></label>
</x-pitmetric.record-editor>
                    <a href="{{ route('dashboard') }}" class="pm-ghost-button">{{ $it ? 'Torna al gestionale' : 'Back to manager' }}</a>
                </div>

                @if ($teams->count() > 1)
                    <div class="mt-5 border-t border-pm-border pt-5"><p class="pm-label">{{ $it ? 'Cambia team senza cambiare pagina' : 'Switch team without leaving this page' }}</p><div class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">@foreach ($teams as $team)<form method="POST" action="{{ route('team.switch', $team) }}">@csrf<button type="submit" class="w-full rounded-xl border px-4 py-3 text-left transition {{ $team->is($workspace) ? 'border-pm-accent/40 bg-pm-accent/10' : 'border-pm-border bg-pm-subtle hover:border-pm-border-strong' }}"><span class="font-bold text-pm-text">{{ $team->name }}</span><span class="mt-1 block text-xs text-pm-muted">{{ $roleLabels[$team->pivot->role] ?? $team->pivot->role }}</span></button></form>@endforeach</div></div>
                @endif
            </section>

            @if ($canManage)
                @php
                    $privileged = $members->filter(fn ($member) => $member->pivot->status === 'active' && in_array($member->pivot->role, \App\Models\WorkspaceMembership::MANAGER_ROLES, true));
                    $withoutMfa = $privileged->filter(fn ($member) => ! $member->hasEnabledTwoFactorAuthentication());
                    $securityLabels = [
                        'team.invitation.created' => $it ? 'Invito creato' : 'Invitation created',
                        'team.invitation.accepted' => $it ? 'Invito accettato' : 'Invitation accepted',
                        'team.invitation.revoked' => $it ? 'Invito revocato' : 'Invitation revoked',
                        'team.membership.updated' => $it ? 'Permessi modificati' : 'Membership updated',
                    ];
                @endphp
                <section class="pm-panel space-y-4 p-5 sm:p-6" aria-labelledby="team-security-heading">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 id="team-security-heading" class="text-lg font-black text-pm-text">{{ $it ? 'Sicurezza del team' : 'Team security' }}</h2>
                        <a class="pm-ghost-button" href="{{ route('security.edit') }}">{{ $it ? 'Sicurezza account' : 'Account security' }}</a>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div class="rounded-xl border border-pm-border bg-pm-subtle p-4"><p class="pm-label">{{ $it ? 'Membri privilegiati attivi' : 'Active privileged members' }}</p><p class="mt-2 text-xl font-black text-pm-text">{{ $privileged->count() }}</p></div>
                        <div class="rounded-xl border border-pm-border bg-pm-subtle p-4"><p class="pm-label">{{ $it ? 'Senza MFA attiva' : 'Without enabled MFA' }}</p><p class="mt-2 text-xl font-black {{ $withoutMfa->isEmpty() ? 'text-pm-success' : 'text-pm-warning' }}">{{ $withoutMfa->count() }}</p></div>
                        <div class="rounded-xl border border-pm-border bg-pm-subtle p-4"><p class="pm-label">{{ $it ? 'Inviti validi in attesa' : 'Valid pending invitations' }}</p><p class="mt-2 text-xl font-black text-pm-text">{{ $invitations->count() }}</p></div>
                    </div>
                    @if ($withoutMfa->isNotEmpty())
                        <p class="text-sm text-pm-text-secondary">{{ $it ? 'MFA consigliata per proprietari e manager:' : 'MFA recommended for owners and managers:' }} {{ $withoutMfa->pluck('name')->join(', ') }}</p>
                    @endif
                    <div>
                        <h3 class="font-bold text-pm-text">{{ $it ? 'Attività di sicurezza recenti' : 'Recent security activity' }}</h3>
                        <div class="mt-3 divide-y divide-pm-border">
                            @forelse ($securityEvents as $event)
                                <div class="flex flex-col gap-2 py-3 sm:flex-row sm:items-start sm:justify-between">
                                    <div class="min-w-0">
                                        <p class="font-semibold text-pm-text break-words">{{ $securityLabels[$event->action] ?? $event->action }} · {{ $event->subject_label }}</p>
                                        <p class="text-xs text-pm-muted">{{ $event->user?->name ?? ($it ? 'Account non disponibile' : 'Account unavailable') }}</p>
                                        @if ($event->action === 'team.membership.updated')
                                            <p class="mt-1 text-xs text-pm-muted">{{ $roleLabels[$event->before_values['role'] ?? ''] ?? '—' }} · {{ $statusLabels[$event->before_values['status'] ?? ''] ?? '—' }} {{ $it ? 'a' : 'to' }} {{ $roleLabels[$event->after_values['role'] ?? ''] ?? '—' }} · {{ $statusLabels[$event->after_values['status'] ?? ''] ?? '—' }}</p>
                                            @if (($event->after_values['revoked_invitations'] ?? 0) > 0)
                                                <p class="text-xs text-pm-muted">{{ $it ? 'Inviti revocati automaticamente:' : 'Automatically revoked invitations:' }} {{ $event->after_values['revoked_invitations'] }}</p>
                                            @endif
                                        @endif
                                    </div>
                                    <time class="shrink-0 text-xs tabular-nums text-pm-muted">{{ $event->created_at?->timezone(config('pitmetric.calendar_timezone'))->format('d/m/Y H:i') }}</time>
                                </div>
                            @empty
                                <p class="py-3 text-sm text-pm-muted">{{ $it ? 'Nessuna attività di sicurezza registrata.' : 'No security activity recorded.' }}</p>
                            @endforelse
                        </div>
                    </div>
                </section>
            @endif

            <section class="pm-panel overflow-hidden">
                <div class="border-b border-pm-border p-5 sm:p-6"><h2 class="text-lg font-black text-pm-text">{{ $it ? 'Membri del team' : 'Team members' }}</h2><p class="mt-1 text-sm text-pm-text-secondary">{{ $it ? 'Ruolo e stato si modificano solo quando apri la relativa modale.' : 'Role and status are edited only when you open the matching modal.' }}</p></div>
                <div class="divide-y divide-pm-border">
                    @foreach ($members as $member)
                        <div class="grid gap-4 p-5 sm:p-6 lg:grid-cols-[1fr_auto] lg:items-center">
                            <div class="min-w-0"><div class="flex flex-wrap items-center gap-2"><p class="font-black text-pm-text">{{ $member->name }}</p><x-pitmetric.status-badge :label="$roleLabels[$member->pivot->role] ?? $member->pivot->role" :variant="$member->pivot->role === 'owner' ? 'success' : 'neutral'" /><x-pitmetric.status-badge :label="$statusLabels[$member->pivot->status] ?? $member->pivot->status" :variant="$member->pivot->status === 'active' ? 'success' : 'warning'" /></div><p class="mt-1 text-sm text-pm-text-secondary">{{ $member->email }}</p><p class="mt-1 text-xs text-pm-muted">{{ $it ? 'Dal' : 'Joined' }} {{ $member->pivot->joined_at?->format('d/m/Y') ?? '—' }}</p></div>
                            @if ($isOwner && $member->pivot->role !== 'owner' && $member->id !== auth()->id())
                                <x-crud-modal id="edit-member-{{ $member->id }}" :title="$it ? 'Modifica membro' : 'Edit member'" :description="$member->name.' · '.$member->email" :trigger="$it ? 'Gestisci' : 'Manage'" trigger-class="pm-ghost-button">
                                    <form method="POST" action="{{ route('team.members.update', $member) }}" class="grid gap-4 sm:grid-cols-2">@csrf @method('PATCH')<label class="grid gap-2"><span class="pm-label">{{ $it ? 'Ruolo' : 'Role' }}</span><select class="pm-input" name="role">@foreach (\App\Models\WorkspaceMembership::INVITABLE_ROLES as $role)<option value="{{ $role }}" @selected($member->pivot->role === $role)>{{ $roleLabels[$role] }}</option>@endforeach</select></label><label class="grid gap-2"><span class="pm-label">Status</span><select class="pm-input" name="status">@foreach (\App\Models\WorkspaceMembership::STATUSES as $status)<option value="{{ $status }}" @selected($member->pivot->status === $status)>{{ $statusLabels[$status] }}</option>@endforeach</select></label><div class="sm:col-span-2 flex justify-end"><button class="pm-race-button" type="submit">{{ $it ? 'Salva modifiche' : 'Save changes' }}</button></div></form>
                                </x-crud-modal>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>

            @if ($canManage && $invitations->isNotEmpty())
                <section class="pm-panel p-5 sm:p-6"><h2 class="text-lg font-black text-pm-text">{{ $it ? 'Inviti in attesa' : 'Pending invitations' }}</h2><div class="mt-4 space-y-3">@foreach ($invitations as $invitation)<div class="rounded-xl border border-pm-border bg-pm-subtle p-4"><div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between"><div><p class="font-bold text-pm-text">{{ $invitation->email }}</p><p class="mt-1 text-xs text-pm-muted">{{ $roleLabels[$invitation->role] ?? $invitation->role }} · {{ $it ? 'scade' : 'expires' }} {{ $invitation->expires_at->format('d/m/Y H:i') }}</p></div><form method="POST" action="{{ route('team.invitations.destroy', $invitation) }}">@csrf @method('DELETE')<button class="text-xs font-bold text-pm-danger hover:underline" type="submit">{{ $it ? 'Revoca' : 'Revoke' }}</button></form></div><input class="pm-input mt-3 w-full font-mono text-xs" readonly value="{{ $inviteLinks[$invitation->id] }}" onclick="this.select()"></div>@endforeach</div></section>
            @endif

            <section class="grid gap-3 md:grid-cols-2 xl:grid-cols-5">@foreach ([['owner', $it ? 'Controllo completo, membri, ruoli e operazioni.' : 'Full control, members, roles and operations.'],['manager', $it ? 'Gestisce operazioni e invita nuovi membri.' : 'Runs operations and invites members.'],['mechanic_engineer', $it ? 'Può creare e modificare dati tecnici e operativi.' : 'Can create and edit technical and operational data.'],['driver', $it ? 'Accesso in lettura al team e ai dati operativi.' : 'Read access to team and operational data.'],['viewer', $it ? 'Consultazione senza modifiche.' : 'Read-only access without changes.']] as [$role, $copy])<article class="rounded-xl border border-pm-border bg-pm-surface p-4"><p class="font-bold text-pm-text">{{ $roleLabels[$role] }}</p><p class="mt-2 text-xs leading-5 text-pm-text-secondary">{{ $copy }}</p></article>@endforeach</section>
        </div>
    </div>
</x-layouts::app>
