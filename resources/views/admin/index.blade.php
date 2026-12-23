@extends('layouts.admin')

@section('title')
    Administration
@endsection

@section('content-header')
    <h1>Administrative Overview<small>A quick glance at your system.</small></h1>
    <ol class="breadcrumb">
        <li><a href="{{ route('admin.index') }}">Admin</a></li>
        <li class="active">Index</li>
    </ol>
@endsection

@section('content')
@php
    $adminUser = Auth::user();
    $upToDate = $version->isLatestPanel();
    // A new major version of Pterodactyl (2.x on a 1.x panel) is another program: told, never offered as an update.
    $nextMajor = $version->getNextMajor();
    // The update of Pterodactyl comes with the one of the theme: with the latest theme, there is nothing to start yet.
    $coreWaits = $theme['known'] && $theme['upToDate'];
    $counts = $overview['counts'];
    // A memory or disk size in MiB, as GB.
    $gb = fn ($mb) => rtrim(rtrim(number_format($mb / 1024, 1), '0'), '.');
    // The colour of a meter: calm until three quarters full, then amber, then red.
    $level = fn ($percent) => $percent === null ? 'ok' : ($percent >= 90 ? 'bad' : ($percent >= 75 ? 'warn' : 'ok'));
    $actions = array_values(array_filter([
        $adminUser->hasAdminPermission('servers.manage') ? ['route' => route('admin.servers.new'), 'icon' => 'fa-server', 'label' => 'Create a server'] : null,
        $adminUser->hasAdminPermission('users.manage') ? ['route' => route('admin.users.new'), 'icon' => 'fa-user-plus', 'label' => 'Create a user'] : null,
        $adminUser->hasAdminPermission('nodes.manage') ? ['route' => route('admin.nodes.new'), 'icon' => 'fa-sitemap', 'label' => 'Add a node'] : null,
        $adminUser->hasAdminPermission('settings.manage') ? ['route' => route('admin.settings'), 'icon' => 'fa-wrench', 'label' => 'Panel settings'] : null,
        $adminUser->root_admin ? ['route' => route('admin.api.index'), 'icon' => 'fa-gamepad', 'label' => 'Application API'] : null,
    ]));
    // The "Update now" button (theme and Pterodactyl): for full administrators, once the update service is installed.
    $canUpdate = $adminUser->root_admin && $updater['available'];
    // The move to Pterodactyl 2.0, with the theme: by the same service, once it knows how (theme 1.61.0 or newer).
    $canMoveToV2 = $canUpdate && $updater['canMoveToV2'];
@endphp

<div class="pd-hero">
    <div>
        <h2><span>Welcome back,</span> {{ $adminUser->name_first ?: $adminUser->username }}</h2>
        <p>Here is what is happening on your panel.</p>
    </div>
    @php
        // Two separate badges: the theme (this GitHub repository) and Pterodactyl itself.
        $themeClass = !$theme['known'] ? '' : ($theme['upToDate'] ? 'pd-version--ok' : 'pd-version--warn');
        $themeIcon = !$theme['known'] ? 'fa-github' : ($theme['upToDate'] ? 'fa-check-circle' : 'fa-exclamation-triangle');
    @endphp
    <div class="pd-versions">
        <div class="pd-version {{ $themeClass }}">
            <i class="fa {{ $themeIcon }}"></i>
            <div>
                <strong>{{ $theme['name'] }}@if (!empty($theme['version']))<span class="pd-version-num">v{{ $theme['version'] }}</span>@endif <span class="pd-version-by"><span>by</span> {{ $theme['author'] }}</span></strong>
                @if (!$theme['known'])
                    <small><a href="{{ $theme['repoUrl'] }}" target="_blank" rel="noopener"><span>See the latest version on GitHub</span></a></small>
                @elseif ($theme['upToDate'])
                    <small><span>Up to date with GitHub</span></small>
                @else
                    <small><a href="{{ $theme['repoUrl'] }}/commits/{{ $theme['branch'] }}" target="_blank" rel="noopener" @if ($theme['message']) title="{{ $theme['message'] }}" @endif><span>An update is available on GitHub</span>@if (!empty($theme['latestVersion']) && $theme['latestVersion'] !== $theme['version']) <span class="pd-version-num">v{{ $theme['latestVersion'] }}</span>@endif</a></small>
                @endif
                <small class="pd-version-core"><a href="{{ route('admin.index', ['check_update' => 1]) }}"><i class="fa fa-refresh"></i> <span>Check now</span></a></small>
            </div>
        </div>
        <div class="pd-version {{ $upToDate ? 'pd-version--ok' : 'pd-version--warn' }}">
            <i class="fa {{ $upToDate ? 'fa-check-circle' : 'fa-exclamation-triangle' }}"></i>
            <div>
                <strong><span>Pterodactyl</span> {{ config('app.version') }}</strong>
                @if ($upToDate)
                    <small><span>Up to date</span></small>
                @else
                    <small><a href="https://github.com/pterodactyl/panel/releases/tag/v{{ $version->getPanel() }}" target="_blank" rel="noopener"><span>Update available:</span> {{ $version->getPanel() }}</a></small>
                    @if ($coreWaits)
                        <small class="pd-version-core"><span>It will come with the next update of the theme</span></small>
                    @elseif ($canUpdate)
                        <small class="pd-version-core"><a href="#" class="pd-update-open"><i class="fa fa-cloud-download"></i> <span>Update now</span></a></small>
                    @endif
                @endif
                @if ($nextMajor)
                    @if ($canMoveToV2)
                        <small class="pd-version-core"><a href="#" class="pd-upgrade-v2-open"><i class="fa fa-rocket"></i> <span>Move to</span> <span data-no-translate>{{ $nextMajor }}</span></a></small>
                    @else
                        <small class="pd-version-core"><span data-no-translate>{{ $nextMajor }}</span> <span>is out: the theme can move your panel to it</span></small>
                    @endif
                @endif
            </div>
        </div>
    </div>
</div>

@php
    $updateBusy = $canUpdate && ($updater['pending'] || $updater['state'] === 'running');
@endphp
@if ($nextMajor && $adminUser->root_admin && !$updateBusy)
<div class="pd-update-note">
    <i class="fa fa-rocket"></i>
    <div class="pd-update-note-body">
        <strong><span>Pterodactyl</span> <span data-no-translate>{{ $nextMajor }}</span> <span>is out, and the theme comes with it.</span></strong>
        <p><span>The panel moves to it with the official upgrade guide: the database is saved first, the 1.x panel is kept next to it, and everything is put back by itself if a step fails. The theme, the shop, the support, the websites and the VPS are installed as 2.0 extensions, with all their data.</span></p>
        @if ($canMoveToV2)
            <div class="pd-update-actions">
                <button type="button" class="btn btn-primary btn-sm pd-upgrade-v2-open"><i class="fa fa-rocket"></i> <span>Move to Pterodactyl 2.0</span></button>
                <details class="pd-update-manual">
                    <summary><span>Or with the command</span></summary>
                    <div class="pd-update-cmd">
                        <code>{{ $theme['v2Command'] }}</code>
                        <button type="button" class="pd-copy-btn" onclick="pdCopyUpdate(this)"><i class="fa fa-clipboard"></i> <span>Copy</span></button>
                    </div>
                </details>
            </div>
        @elseif ($canUpdate)
            <p class="pd-update-hint"><i class="fa fa-info-circle"></i> <span>Update the theme first ("Update now"): the update service then learns how to move the panel to 2.0, and the button shows here.</span></p>
        @else
            <p><span>Run this command as root, on the panel server:</span></p>
            <div class="pd-update-cmd">
                <code>{{ $theme['v2Command'] }}</code>
                <button type="button" class="pd-copy-btn" onclick="pdCopyUpdate(this)"><i class="fa fa-clipboard"></i> <span>Copy</span></button>
            </div>
        @endif
    </div>
</div>
@endif
@if (($theme['known'] && !$theme['upToDate']) || $updateBusy)
<div class="pd-update-note">
    <i class="fa fa-arrow-circle-up"></i>
    <div class="pd-update-note-body">
        <strong><span>An update of the theme is available.</span></strong>
        @if ($canUpdate)
            <p><span>Update with one click: the panel goes into maintenance for a few minutes, then comes back by itself.</span></p>
            <div class="pd-update-actions">
                <button type="button" class="btn btn-primary btn-sm" id="pdThemeUpdateOpen"><i class="fa fa-cloud-download"></i> <span>Update now</span></button>
                <details class="pd-update-manual">
                    <summary><span>Or with the command</span></summary>
                    <div class="pd-update-cmd">
                        <code id="pd-update-command">{{ $theme['command'] }}</code>
                        <button type="button" class="pd-copy-btn" onclick="pdCopyUpdate(this)"><i class="fa fa-clipboard"></i> <span>Copy</span></button>
                    </div>
                </details>
            </div>
        @else
            <p><span>Please update your panel with this command (as root, on the panel server):</span></p>
            <div class="pd-update-cmd">
                <code id="pd-update-command">{{ $theme['command'] }}</code>
                <button type="button" class="pd-copy-btn" onclick="pdCopyUpdate(this)"><i class="fa fa-clipboard"></i> <span>Copy</span></button>
            </div>
            @if ($adminUser->root_admin)
                <p class="pd-update-hint"><i class="fa fa-info-circle"></i> <span>Run it once more: it also turns on the "Update now" button, so the next updates are done from here with one click.</span></p>
            @endif
        @endif
    </div>
</div>
@endif

@if ($canUpdate)
<div class="modal fade" id="pdThemeUpdateModal" tabindex="-1" role="dialog" data-backdrop="static" data-keyboard="false">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title" id="pdThemeUpdateTitle"><i class="fa fa-cloud-download"></i> <span>Update the theme</span></h4>
                <h4 class="modal-title" id="pdUpgradeV2Title" style="display: none;"><i class="fa fa-rocket"></i> <span>Move to Pterodactyl 2.0</span></h4>
            </div>
            <div class="modal-body">
                <div id="pdThemeUpdateAsk">
                    <p><span>The latest version of the theme will be downloaded from GitHub and installed on this server, exactly like the command.</span></p>
                    <ul class="pd-update-steps">
                        <li><span>The files that change are saved first: an update can always be undone.</span></li>
                        <li><span>The panel shows its maintenance page for a few minutes, while the dashboard is compiled.</span></li>
                        <li><span>If Pterodactyl is older than the version the theme is made for, it is updated first with the official release (the whole panel is saved before).</span></li>
                        <li><span>Game servers keep running: Wings is not touched.</span></li>
                    </ul>
                    <label class="pd-switch" style="margin-top: 12px;"><input type="checkbox" id="pdThemeUpdateNotify" checked><i class="pd-switch-track"></i><span>Tell the users (bell of the panel and status page)</span></label>
                </div>
                @if ($canMoveToV2)
                <div id="pdUpgradeV2Ask" style="display: none;">
                    <p><span>The newest Pterodactyl 2.x is installed with the official upgrade guide, then the theme and its features as 2.0 extensions.</span></p>
                    <ul class="pd-update-steps">
                        <li><span>The database and the .env file are saved first, and the 1.x panel stays next to the new one: if a step fails, everything is put back by itself.</span></li>
                        <li><span>PHP 8.3 is installed when the server has an older one.</span></li>
                        <li><span>The panel shows its maintenance page for about a quarter of an hour.</span></li>
                        <li><span>Game servers keep running: Wings is not touched, and Wings 1.x works with the 2.0 panel.</span></li>
                        <li><span>Shop, support and Discord, websites, domains, mail, VPS, profile pictures: everything is kept.</span></li>
                        <li><span>Afterwards, change the webhook addresses at Stripe and SumUp and the two addresses at Discord: the end of the update shows them.</span></li>
                    </ul>
                    <p class="pd-update-hint"><i class="fa fa-info-circle"></i> <span>Not in 2.0 yet (their data is kept and they come back with later updates): staff roles, suspensions and backup plans, bell notifications and the status page, My files, passkeys and push notifications, phpMyAdmin opened from the panel.</span></p>
                    <label class="pd-switch" style="margin-top: 12px;"><input type="checkbox" id="pdUpgradeV2Notify" checked><i class="pd-switch-track"></i><span>Tell the users (bell of the panel and status page)</span></label>
                </div>
                @endif
                <div id="pdThemeUpdateProgress" style="display: none;">
                    <p class="pd-update-state" id="pdThemeUpdateState"><i class="fa fa-circle-o-notch fa-spin"></i> <span>Starting the update…</span></p>
                    <div class="pd-term">
                        <div class="pd-term-bar">
                            <i class="is-red"></i><i class="is-yellow"></i><i class="is-green"></i>
                            <span>root@panel: install.sh --update</span>
                            <em><b id="pdThemeUpdateLines">0</b> <span>lines</span></em>
                        </div>
                        <div class="pd-update-log" id="pdThemeUpdateLog" role="log" aria-live="polite"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" id="pdThemeUpdateCancel" data-dismiss="modal"><span>Cancel</span></button>
                <button type="button" class="btn btn-primary" id="pdThemeUpdateStart"><i class="fa fa-play"></i> <span>Start the update</span></button>
                <button type="button" class="btn btn-success" id="pdThemeUpdateReload" style="display: none;" onclick="window.location.reload(true)"><i class="fa fa-refresh"></i> <span>Reload the page</span></button>
            </div>
        </div>
    </div>
</div>
{{-- Texts used by the script, in elements so the translator of the page puts them in the right language. --}}
<span hidden id="pdThemeUpdateT-pending">Waiting for the update service…</span>
<span hidden id="pdThemeUpdateT-running">Updating… do not close this page.</span>
<span hidden id="pdThemeUpdateT-restarting">The panel is restarting…</span>
<span hidden id="pdThemeUpdateT-done">The update is finished.</span>
<span hidden id="pdThemeUpdateT-failed">The update failed. The previous files were put back: the panel still works.</span>
<span hidden id="pdThemeUpdateT-forbidden">Only full administrators can update the panel.</span>
<span hidden id="pdThemeUpdateT-expired">The page has expired. Reload it and try again.</span>
<span hidden id="pdThemeUpdateT-busy">Too many requests. Wait a minute and try again.</span>
<span hidden id="pdThemeUpdateT-v2done">Pterodactyl 2.0 is installed. Open the panel: it has its new look.</span>
<span hidden id="pdThemeUpdateT-stuck">The update service does not answer. On the server, check: systemctl status pterodactyl-theme-update.path</span>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var startUrl = @json(route('admin.theme-update'));
        var statusUrl = @json(route('admin.theme-update.status'));
        var token = (document.querySelector('meta[name="_token"]') || {}).content || '';
        var modal = window.jQuery ? window.jQuery('#pdThemeUpdateModal') : null;
        var stateEl = document.getElementById('pdThemeUpdateState');
        var logEl = document.getElementById('pdThemeUpdateLog');
        var asked = 0;
        var finished = false;
        var polling = false;
        // "update" (the theme) or "v2" (the move to Pterodactyl 2.0).
        var target = 'update';

        function text(key) {
            var el = document.getElementById('pdThemeUpdateT-' + key);

            return el ? el.textContent : key;
        }

        function show(key, icon, cls) {
            stateEl.className = 'pd-update-state' + (cls ? ' ' + cls : '');
            stateEl.innerHTML = '';
            var i = document.createElement('i');
            i.className = 'fa ' + icon;
            var span = document.createElement('span');
            span.textContent = text(key);
            stateEl.appendChild(i);
            stateEl.appendChild(document.createTextNode(' '));
            stateEl.appendChild(span);
        }

        function progressView() {
            document.getElementById('pdThemeUpdateAsk').style.display = 'none';
            document.getElementById('pdThemeUpdateProgress').style.display = '';
            document.getElementById('pdThemeUpdateStart').style.display = 'none';
            document.getElementById('pdThemeUpdateCancel').style.display = 'none';
        }

        function end(ok) {
            finished = true;
            var v2 = ok && target === 'v2';
            show(v2 ? 'v2done' : (ok ? 'done' : 'failed'), ok ? 'fa-check-circle' : 'fa-times-circle', ok ? 'is-ok' : 'is-bad');
            var reload = document.getElementById('pdThemeUpdateReload');
            reload.style.display = '';
            // The 2.0 panel has no admin page at this address: it opens on its home page.
            if (v2) { reload.onclick = function () { window.location.href = '/'; }; }
        }

        function useTarget(value) {
            target = value;
            var v2 = value === 'v2';
            var v2Ask = document.getElementById('pdUpgradeV2Ask');
            document.getElementById('pdThemeUpdateAsk').style.display = v2 ? 'none' : '';
            if (v2Ask) { v2Ask.style.display = v2 ? '' : 'none'; }
            document.getElementById('pdThemeUpdateTitle').style.display = v2 ? 'none' : '';
            document.getElementById('pdUpgradeV2Title').style.display = v2 ? '' : 'none';
        }

        // The log of install.sh, as in a terminal: its colours are read from the start of each line (the escape codes of
        // the terminal are removed), the rest (Composer, Yarn) stays grey.
        var shown = '';
        function line(raw) {
            var clean = raw.replace(/\x1b\[[0-9;]*m/g, '').replace(/\r/g, '');
            var kind = /^==> /.test(clean) ? 'step' : /^ v /.test(clean) ? 'ok' : /^ ! /.test(clean) ? 'warn'
                : /^ x /.test(clean) ? 'bad' : /^ \* /.test(clean) ? 'info' : 'out';
            var el = document.createElement('div');
            el.className = 'pd-log-' + kind;
            el.textContent = clean.replace(/^(==>| v | ! | x | \* )\s*/, '') || ' ';
            if (kind !== 'out') {
                var mark = document.createElement('b');
                mark.textContent = { step: '›', ok: '✓', warn: '!', bad: '✕', info: '•' }[kind];
                el.insertBefore(mark, el.firstChild);
            }
            return el;
        }
        function paint(log) {
            if (log === shown) { return; }
            var atBottom = logEl.scrollTop + logEl.clientHeight >= logEl.scrollHeight - 20;
            // Only the new lines are added when the log grew; it is drawn again when it started over.
            var lines = log.split('\n');
            if (shown && log.indexOf(shown) === 0) {
                var before = shown.split('\n');
                logEl.removeChild(logEl.lastChild);
                lines = lines.slice(before.length - 1);
            } else {
                logEl.innerHTML = '';
            }
            lines.forEach(function (raw) { logEl.appendChild(line(raw)); });
            shown = log;
            document.getElementById('pdThemeUpdateLines').textContent = logEl.childNodes.length;
            if (atBottom) { logEl.scrollTop = logEl.scrollHeight; }
        }

        function render(status) {
            if (status.v2Live) {
                end(true);
                return;
            }
            if (status.toV2 && target !== 'v2') {
                useTarget('v2');
            }
            if (status.log) {
                paint(status.log);
            }
            logEl.classList.toggle('is-running', !finished && status.state !== 'done' && status.state !== 'failed');
            var late = Date.now() - asked > 45000;
            if (status.state === 'running') {
                show('running', 'fa-circle-o-notch fa-spin');
            } else if (status.pending) {
                show(late ? 'stuck' : 'pending', 'fa-hourglass-half', late ? 'is-bad' : '');
            } else if ((status.state === 'done' || status.state === 'failed') && status.startedAt && status.startedAt * 1000 >= asked - 5000) {
                end(status.state === 'done');
            }
        }

        function poll() {
            if (finished) { return; }
            fetch(statusUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                .then(function (response) {
                    // Once the 2.0 panel answers, this address is not the 1.x page any more: the move is done (when it
                    // fails, the 1.x panel is put back and answers here again, with "failed").
                    var json = /json/.test(response.headers.get('content-type') || '');
                    if (target === 'v2' && ([401, 404, 405].indexOf(response.status) !== -1 || (response.ok && !json))) {
                        return { v2Live: true };
                    }
                    if (!response.ok) { throw new Error(String(response.status)); }

                    return response.json();
                })
                .then(render)
                // During the update the panel answers with its maintenance page: it is restarting.
                .catch(function () { if (!finished) { show('restarting', 'fa-circle-o-notch fa-spin'); } })
                .then(function () { if (!finished) { window.setTimeout(poll, 2500); } });
        }

        function follow() {
            progressView();
            if (!polling) { polling = true; poll(); }
        }

        var openers = document.querySelectorAll('#pdThemeUpdateOpen, .pd-update-open');
        Array.prototype.forEach.call(openers, function (opener) {
            opener.addEventListener('click', function (event) {
                event.preventDefault();
                useTarget('update');
                if (modal) { modal.modal('show'); }
            });
        });
        Array.prototype.forEach.call(document.querySelectorAll('.pd-upgrade-v2-open'), function (opener) {
            opener.addEventListener('click', function (event) {
                event.preventDefault();
                if (!document.getElementById('pdUpgradeV2Ask')) { return; }
                useTarget('v2');
                if (modal) { modal.modal('show'); }
            });
        });

        document.getElementById('pdThemeUpdateStart').addEventListener('click', function () {
            var button = this;
            button.disabled = true;
            asked = Date.now();
            fetch(startUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({
                    target: target,
                    notify: !!(document.getElementById(target === 'v2' ? 'pdUpgradeV2Notify' : 'pdThemeUpdateNotify') || {}).checked,
                }),
            })
                .then(function (response) {
                    return response.json().catch(function () { return {}; }).then(function (body) {
                        if (!response.ok) {
                            var known = { 403: 'forbidden', 419: 'expired', 429: 'busy' };
                            throw new Error(body.error || (known[response.status] ? text(known[response.status]) : String(response.status)));
                        }

                        return body;
                    });
                })
                .then(function (status) { follow(); render(status); })
                .catch(function (error) {
                    button.disabled = false;
                    progressView();
                    stateEl.className = 'pd-update-state is-bad';
                    stateEl.textContent = error.message;
                });
        });

        // An update already asked or running when the page opens: follow it.
        @if ($updateBusy)
            asked = {{ (int) (($updater['startedAt'] ?? time()) * 1000) }};
            useTarget(@json($updater['toV2'] ? 'v2' : 'update'));
            if (modal) { modal.modal('show'); }
            follow();
        @endif
    });
</script>
@endif

@if (!empty($counts))
<div class="row pd-tiles">
    @isset($counts['servers'])
        <div class="col-xs-6 col-md-3">
            <a class="pd-tile" href="{{ route('admin.servers') }}">
                <span class="pd-tile-icon pd-tile-icon--indigo"><i class="fa fa-server"></i></span>
                <span class="pd-tile-body">
                    <small>Servers</small>
                    <strong>{{ $counts['servers']['total'] }}</strong>
                    @if ($counts['servers']['attention'] > 0)
                        <em class="pd-warn">{{ $counts['servers']['attention'] }} <span>need attention</span></em>
                    @elseif ($counts['servers']['suspended'] > 0)
                        <em>{{ $counts['servers']['suspended'] }} <span>suspended</span></em>
                    @else
                        <em><span>All running normally</span></em>
                    @endif
                </span>
            </a>
        </div>
    @endisset
    @isset($counts['users'])
        <div class="col-xs-6 col-md-3">
            <a class="pd-tile" href="{{ route('admin.users') }}">
                <span class="pd-tile-icon pd-tile-icon--cyan"><i class="fa fa-users"></i></span>
                <span class="pd-tile-body">
                    <small>Users</small>
                    <strong>{{ $counts['users']['total'] }}</strong>
                    <em>{{ $counts['users']['admins'] }} <span>administrators</span></em>
                </span>
            </a>
        </div>
    @endisset
    @isset($counts['nodes'])
        <div class="col-xs-6 col-md-3">
            <a class="pd-tile" href="{{ route('admin.nodes') }}">
                <span class="pd-tile-icon pd-tile-icon--green"><i class="fa fa-sitemap"></i></span>
                <span class="pd-tile-body">
                    <small>Nodes</small>
                    <strong>{{ $counts['nodes']['total'] }}</strong>
                    @if ($counts['nodes']['maintenance'] > 0)
                        <em class="pd-warn">{{ $counts['nodes']['maintenance'] }} <span>in maintenance</span></em>
                    @else
                        <em><span>All available</span></em>
                    @endif
                </span>
            </a>
        </div>
    @endisset
    @isset($counts['locations'])
        <div class="col-xs-6 col-md-3">
            <a class="pd-tile" href="{{ route('admin.locations') }}">
                <span class="pd-tile-icon pd-tile-icon--violet"><i class="fa fa-globe"></i></span>
                <span class="pd-tile-body">
                    <small>Locations</small>
                    <strong>{{ $counts['locations']['total'] }}</strong>
                    <em><span>Where your nodes are</span></em>
                </span>
            </a>
        </div>
    @endisset
</div>
@endif

<div class="row">
    @isset($counts['nodes'])
    <div class="col-md-8">
        <div class="pd-card">
            <div class="pd-card-head">
                <h3><i class="fa fa-sitemap"></i> <span>Node capacity</span></h3>
                <a href="{{ route('admin.nodes') }}"><span>All nodes</span> <i class="fa fa-angle-right"></i></a>
            </div>
            @forelse ($overview['nodes'] as $node)
                <a class="pd-node" href="{{ route('admin.nodes.view', $node['id']) }}">
                    <div class="pd-node-name">
                        <strong>{{ $node['name'] }}</strong>
                        <small>
                            @if ($node['location']) {{ $node['location'] }} · @endif{{ $node['servers'] }} <span>servers</span>
                            @if ($node['maintenance']) · <b class="pd-warn"><span>Maintenance</span></b> @endif
                        </small>
                    </div>
                    @foreach (['memory' => 'Memory', 'disk' => 'Disk'] as $key => $label)
                        @php($usage = $node[$key])
                        <div class="pd-node-meter">
                            <div class="pd-meter-line">
                                <span>{{ $label }}</span>
                                <b>{{ $gb($usage['allocated']) }} / {{ $gb($usage['total']) }} GB</b>
                            </div>
                            <div class="pd-meter"><i class="pd-meter--{{ $level($usage['percent']) }}" style="width: {{ min(100, $usage['percent'] ?? 0) }}%"></i></div>
                        </div>
                    @endforeach
                </a>
            @empty
                <p class="pd-empty"><span>No node yet.</span></p>
            @endforelse
            <p class="pd-hint"><span>The bars show what is promised to servers, not what they use right now.</span></p>
        </div>
    </div>
    @endisset
    <div class="{{ isset($counts['nodes']) ? 'col-md-4' : 'col-md-12' }}">
        @isset($counts['users'])
        <div class="pd-card" id="pd-online" data-url="{{ route('admin.presence', [], false) }}" data-user-url="{{ route('admin.users.view', ['user' => '__ID__'], false) }}" data-me="{{ $adminUser->id }}" data-can-watch="{{ $adminUser->hasAdminPermission('users.manage') ? '1' : '0' }}">
            <div class="pd-card-head">
                <h3><i class="fa fa-circle pd-live"></i> <span>Active now</span></h3>
                <span class="pd-pill pd-pill--live" id="pd-online-count">{{ count($overview['online']) }}</span>
            </div>
            <div id="pd-online-list"></div>
            <p class="pd-empty" id="pd-online-empty" style="display:none"><span>Nobody is on the panel right now.</span></p>
        </div>
        @endisset
        @if (!empty($actions))
        <div class="pd-card">
            <div class="pd-card-head"><h3><i class="fa fa-bolt"></i> <span>Quick actions</span></h3></div>
            <div class="pd-actions">
                @foreach ($actions as $action)
                    <a href="{{ $action['route'] }}"><i class="fa {{ $action['icon'] }}"></i> <span>{{ $action['label'] }}</span> <i class="fa fa-angle-right pd-go"></i></a>
                @endforeach
            </div>
        </div>
        @endif
        <div class="pd-card">
            <div class="pd-card-head"><h3><i class="fa fa-life-ring"></i> <span>Help and links</span></h3></div>
            <div class="pd-actions">
                <a href="https://pterodactyl.io" target="_blank" rel="noopener"><i class="fa fa-book"></i> <span>Documentation</span> <i class="fa fa-external-link pd-go"></i></a>
                <a href="https://github.com/MisterSuki/panel-Pterodactyl-Modern-Indigo" target="_blank" rel="noopener"><i class="fa fa-github"></i> <span>This theme on GitHub</span> <i class="fa fa-external-link pd-go"></i></a>
                <a href="https://discord.gg/Uuspbe2zWt" target="_blank" rel="noopener"><i class="fa fa-comments"></i> <span>The theme's Discord</span> <i class="fa fa-external-link pd-go"></i></a>
                <a href="https://github.com/pterodactyl/panel" target="_blank" rel="noopener"><i class="fa fa-code-fork"></i> <span>Pterodactyl on GitHub</span> <i class="fa fa-external-link pd-go"></i></a>
            </div>
        </div>
    </div>
</div>

@if (!empty($overview['recent_servers']) || !empty($overview['recent_users']))
<div class="row">
    @if (!empty($overview['recent_servers']))
    <div class="{{ !empty($overview['recent_users']) ? 'col-md-6' : 'col-md-12' }}">
        <div class="pd-card">
            <div class="pd-card-head">
                <h3><i class="fa fa-server"></i> <span>Latest servers</span></h3>
                <a href="{{ route('admin.servers') }}"><span>All servers</span> <i class="fa fa-angle-right"></i></a>
            </div>
            @foreach ($overview['recent_servers'] as $server)
                <a class="pd-row" href="{{ route('admin.servers.view', $server['id']) }}">
                    <span class="pd-row-main">
                        <strong>{{ $server['name'] }}</strong>
                        <small>{{ $server['owner'] }} @if ($server['node']) · {{ $server['node'] }} @endif</small>
                    </span>
                    @if ($server['status'] === 'suspended')
                        <span class="pd-pill pd-pill--bad"><span>Suspended</span></span>
                    @elseif ($server['status'])
                        <span class="pd-pill pd-pill--warn"><span>Installing</span></span>
                    @endif
                    <time title="{{ $server['created_at'] }}">{{ $server['created_at']?->diffForHumans() }}</time>
                </a>
            @endforeach
        </div>
    </div>
    @endif
    @if (!empty($overview['recent_users']))
    <div class="{{ !empty($overview['recent_servers']) ? 'col-md-6' : 'col-md-12' }}">
        <div class="pd-card">
            <div class="pd-card-head">
                <h3><i class="fa fa-users"></i> <span>Latest users</span></h3>
                <a href="{{ route('admin.users') }}"><span>All users</span> <i class="fa fa-angle-right"></i></a>
            </div>
            @foreach ($overview['recent_users'] as $user)
                <a class="pd-row" href="{{ route('admin.users.view', $user['id']) }}">
                    <span class="pd-row-main">
                        <strong>{{ $user['username'] }}</strong>
                        <small>{{ $user['email'] }}</small>
                    </span>
                    @if ($user['admin'])
                        <span class="pd-pill pd-pill--info"><span>Administrator</span></span>
                    @endif
                    @if ($user['discord'])
                        <span class="pd-pill pd-pill--discord"><i class="fa fa-comments"></i> Discord</span>
                    @endif
                    <time title="{{ $user['created_at'] }}">{{ $user['created_at']?->diffForHumans() }}</time>
                </a>
            @endforeach
        </div>
    </div>
    @endif
</div>
@endif
@endsection

@isset($overview['counts']['users'])
@section('footer-scripts')
    @parent
    @if ($adminUser->hasAdminPermission('users.manage'))
        @include('admin.partials.screen-viewer')
    @endif
    <script>
        (function () {
            var card = document.getElementById('pd-online');
            if (!card) { return; }
            var list = document.getElementById('pd-online-list');
            var empty = document.getElementById('pd-online-empty');
            var count = document.getElementById('pd-online-count');
            var me = String(card.getAttribute('data-me'));
            var userUrl = card.getAttribute('data-user-url');
            var canWatch = card.getAttribute('data-can-watch') === '1';
            var people = @json($overview['online']);
            // The pages the dashboard can tell about, by code. The texts are translated with the rest of the page.
            var pages = {
                dashboard: 'Dashboard', console: 'Console', files: 'Files', databases: 'Databases', schedules: 'Schedules',
                users: 'Users', backups: 'Backups', network: 'Network', startup: 'Startup', settings: 'Settings',
                activity: 'Activity', account: 'Account', tickets: 'Support', admin: 'Administration', server: 'Server',
                panel: 'On the panel'
            };
            var fetchedAt = Date.now();

            function el(tag, className, text) {
                var node = document.createElement(tag);
                if (className) { node.className = className; }
                if (text !== undefined) { node.textContent = text; }
                return node;
            }

            // "Just now", "42 s" or "3 min": the number and the unit are apart, so the unit can be translated.
            function age(seconds) {
                var time = el('time', 'pd-age');
                if (seconds < 10) {
                    time.appendChild(el('span', null, 'Just now'));
                } else if (seconds < 60) {
                    time.appendChild(document.createTextNode(seconds + ' '));
                    time.appendChild(el('span', null, 's'));
                } else {
                    time.appendChild(document.createTextNode(Math.floor(seconds / 60) + ' '));
                    time.appendChild(el('span', null, 'min'));
                }
                return time;
            }

            function row(person) {
                var link = el('a', 'pd-row');
                link.href = userUrl.replace('__ID__', encodeURIComponent(person.id));
                var img = el('img', 'pd-avatar');
                img.src = person.avatar;
                img.alt = '';
                img.width = 32;
                img.height = 32;
                link.appendChild(img);

                var main = el('span', 'pd-row-main');
                var name = el('strong', null, person.username);
                main.appendChild(name);
                // Where the person is: the page, and the server if it is a page of a server.
                var where = el('small');
                where.appendChild(el('span', null, pages[person.page] || pages.panel));
                if (person.server) {
                    where.appendChild(document.createTextNode(' \u00b7 ' + person.server));
                }
                main.appendChild(where);
                link.appendChild(main);

                if (String(person.id) === me) {
                    link.appendChild(el('span', 'pd-pill pd-pill--info')).appendChild(el('span', null, 'You'));
                } else if (person.admin) {
                    link.appendChild(el('span', 'pd-pill pd-pill--info')).appendChild(el('span', null, 'Administrator'));
                }
                link.appendChild(age(person.seconds + Math.round((Date.now() - fetchedAt) / 1000)));
                link.setAttribute('data-seconds', person.seconds);

                // The eye: asks the person to share their screen (they have to accept).
                if (canWatch && String(person.id) !== me) {
                    var eye = el('button', 'pd-eye pd-eye--icon');
                    eye.type = 'button';
                    eye.title = 'Ask to see their screen';
                    eye.appendChild(el('i', 'fa fa-eye'));
                    eye.addEventListener('click', function (event) {
                        event.preventDefault();
                        event.stopPropagation();
                        window.pdScreen.open(person.id, person.username);
                    });
                    link.appendChild(eye);
                }

                return link;
            }

            function render() {
                list.textContent = '';
                people.forEach(function (person) { list.appendChild(row(person)); });
                count.textContent = people.length;
                empty.style.display = people.length === 0 ? '' : 'none';
            }

            // Between two answers of the server the ages go on counting.
            function tick() {
                var elapsed = Math.round((Date.now() - fetchedAt) / 1000);
                Array.prototype.forEach.call(list.children, function (link, index) {
                    var seconds = people[index].seconds + elapsed;
                    var current = link.querySelector('.pd-age');
                    var fresh = age(seconds);
                    if (current && current.textContent !== fresh.textContent) { link.replaceChild(fresh, current); }
                });
            }

            function refresh() {
                if (document.hidden) { return; }
                fetch(card.getAttribute('data-url'), { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(function (response) { return response.ok ? response.json() : null; })
                    .then(function (body) {
                        if (body && Array.isArray(body.data)) {
                            people = body.data;
                            fetchedAt = Date.now();
                            render();
                        }
                    })
                    .catch(function () { /* the list keeps its last state until the next try */ });
            }

            render();
            window.setInterval(refresh, 5000);
            window.setInterval(tick, 1000);
            document.addEventListener('visibilitychange', refresh);
        })();

        function pdCopyUpdate(button) {
            // The command next to the button (the update of the theme, or the move to 2.0).
            var text = (button.parentNode && button.parentNode.querySelector('code')) || document.getElementById('pd-update-command');
            if (!text) { return; }
            var value = text.textContent.trim();
            var done = function () {
                var label = button.querySelector('span');
                if (label) { label.textContent = 'Copied'; window.setTimeout(function () { label.textContent = 'Copy'; }, 2000); }
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(value).then(done).catch(function () {});
            } else {
                var range = document.createRange();
                range.selectNodeContents(text);
                var sel = window.getSelection();
                sel.removeAllRanges();
                sel.addRange(range);
                try { document.execCommand('copy'); done(); } catch (e) { /* the person can still select it by hand */ }
            }
        }
    </script>
@endsection
@endisset
