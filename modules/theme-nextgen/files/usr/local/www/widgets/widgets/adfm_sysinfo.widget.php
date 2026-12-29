<?php
/*
 * adfm_sysinfo.widget.php
 *
 * Card compacto estilo FortiOS 7.4 com apenas 7 informações essenciais:
 * Hostname, Device ID, Firmware, Mode, System time, Uptime e WAN IP.
 * Autocontido: injeta estilos base caso o CSS externo esteja em cache.
 */

require_once('guiconfig.inc');
if (file_exists('/usr/local/www/includes/functions.inc.php')) {
    require_once('includes/functions.inc.php');
}

$hostname = (string)(function_exists('config_get_path') ? config_get_path('system/hostname', 'pfSense') : 'pfSense');
$domain = (string)(function_exists('config_get_path') ? config_get_path('system/domain', '') : '');
$fqdn = $domain !== '' ? "{$hostname}.{$domain}" : $hostname;

$netgateId = function_exists('system_get_uniqueid') ? (string)system_get_uniqueid() : '';
$version = function_exists('g_get') ? (string)g_get('product_version') : '';
if ($version === '' && file_exists('/etc/version')) {
    $version = trim((string)@file_get_contents('/etc/version'));
}

$haEnabled = false;
if (function_exists('config_get_path')) {
    $haSyncTo = (string)config_get_path('hasync/synchronizetoip', '');
    $haEnabled = $haSyncTo !== '';
}
$modeText = $haEnabled ? 'HA Cluster' : 'Standalone';

$uptime = function_exists('get_uptime') ? (string)get_uptime() : '—';
$sysTime = date('Y/m/d H:i:s');
$wanIp = (function_exists('get_interface_ip')) ? (string)get_interface_ip('wan') : '';
if ($wanIp === '') {
    $wanIp = '—';
}

$statesText = function_exists('get_pfstate') ? (string)get_pfstate(false) : '';
$safeId = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string)($widgetname ?? 'adfm_sysinfo-0'));
?>
<div class="adfm-sysinfo-wrap" style="padding:4px 8px;">
    <table class="table table-condensed adfm-sysinfo-table" style="margin-bottom:0;font-size:12.5px;">
        <tbody>
            <tr>
                <th style="width:38%;font-weight:500;">Hostname</th>
                <td><strong><?=htmlspecialchars($fqdn, ENT_QUOTES, 'UTF-8')?></strong></td>
            </tr>
            <tr>
                <th style="font-weight:500;">Device ID</th>
                <td><span class="adfm-mono" style="font-family:monospace;font-size:12px;"><?=htmlspecialchars($netgateId !== '' ? $netgateId : 'N/A', ENT_QUOTES, 'UTF-8')?></span></td>
            </tr>
            <tr>
                <th style="font-weight:500;">Firmware</th>
                <td><?=htmlspecialchars($version !== '' ? $version : 'pfSense', ENT_QUOTES, 'UTF-8')?></td>
            </tr>
            <tr>
                <th style="font-weight:500;">Mode</th>
                <td><?=htmlspecialchars($modeText, ENT_QUOTES, 'UTF-8')?><?=($statesText !== '' ? ' <span class="text-muted small">(' . htmlspecialchars($statesText, ENT_QUOTES, 'UTF-8') . ' states)</span>' : '')?></td>
            </tr>
            <tr>
                <th style="font-weight:500;">System time</th>
                <td id="<?=$safeId?>_time"><?=htmlspecialchars($sysTime, ENT_QUOTES, 'UTF-8')?></td>
            </tr>
            <tr>
                <th style="font-weight:500;">Uptime</th>
                <td id="<?=$safeId?>_uptime"><?=htmlspecialchars($uptime, ENT_QUOTES, 'UTF-8')?></td>
            </tr>
            <tr>
                <th style="font-weight:500;">WAN IP</th>
                <td><span class="adfm-mono" style="font-family:monospace;font-size:12px;"><?=htmlspecialchars($wanIp, ENT_QUOTES, 'UTF-8')?></span></td>
            </tr>
        </tbody>
    </table>
</div>
<script type="text/javascript">
//<![CDATA[
(function () {
    if (!document.getElementById('adfm-widgets-inline-css')) {
        var st = document.createElement('style');
        st.id = 'adfm-widgets-inline-css';
        st.textContent =
            '.adfm-chart-wrap{padding:8px 10px 10px 10px;}' +
            '.adfm-chart-svg{width:100%;height:auto;display:block;}' +
            '.adfm-chart-footer{margin-top:6px;padding-top:6px;border-top:1px solid rgba(148,163,184,0.28);display:flex;align-items:center;justify-content:space-between;font-size:12px;gap:8px;flex-wrap:wrap;}' +
            '.adfm-if-pill{display:inline-block;padding:1px 6px;border-radius:3px;font-size:11px;font-weight:600;border:1px solid rgba(148,163,184,0.4);}' +
            '.adfm-dot{display:inline-block;width:8px;height:8px;border-radius:2px;margin-right:3px;vertical-align:middle;}';
        document.head.appendChild(st);
    }

    if (!window.AdfmDashboardPoller) {
        window.AdfmDashboardPoller = {
            subscribers: [],
            timer: null,
            busy: false,
            subscribe: function (fn) {
                this.subscribers.push(fn);
                if (!this.timer) {
                    var self = this;
                    self.poll();
                    this.timer = setInterval(function () { self.poll(); }, 2000);
                }
            },
            poll: function () {
                if (this.busy) return;
                this.busy = true;
                var self = this;
                var xhr = new XMLHttpRequest();
                xhr.open('GET', '/adfm_dashboard_api.php?_t=' + Date.now(), true);
                xhr.onreadystatechange = function () {
                    if (xhr.readyState !== 4) return;
                    self.busy = false;
                    if (xhr.status !== 200) return;
                    try {
                        var data = JSON.parse(xhr.responseText);
                        for (var i = 0; i < self.subscribers.length; i++) {
                            try { self.subscribers[i](data); } catch (e) {}
                        }
                    } catch (e) {}
                };
                xhr.send(null);
            }
        };
    }

    var id = <?=json_encode($safeId)?>;
    window.AdfmDashboardPoller.subscribe(function (data) {
        var tEl = document.getElementById(id + '_time');
        var uEl = document.getElementById(id + '_uptime');
        if (tEl && data.system_time) tEl.textContent = data.system_time;
        if (uEl && data.uptime) uEl.textContent = data.uptime;
    });
})();
//]]>
</script>
