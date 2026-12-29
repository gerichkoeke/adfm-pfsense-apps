<?php
/*
 * adfm_bandwidth.widget.php
 *
 * Card multi-instância estilo FortiOS 7.4 para tráfego (Inbound/Outbound)
 * de UMA interface selecionável por card. Atributos SVG inline garantem
 * cores corretas mesmo com CSS em cache ou tema nativo do pfSense.
 */

require_once('guiconfig.inc');
require_once('pfsense-utils.inc');
require_once('ipsec.inc');
require_once('functions.inc');

$ifdescrs = function_exists('get_configured_interface_with_descr') ? get_configured_interface_with_descr() : [];
if (!is_array($ifdescrs)) {
    $ifdescrs = [];
}
if (function_exists('ipsec_enabled') && ipsec_enabled()) {
    $ifdescrs['enc0'] = 'IPsec';
}

$thisWidgetKey = (string)($widgetname ?? 'adfm_bandwidth-0');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['adfm_bw_widgetkey'] ?? '') === $thisWidgetKey) {
    $chosenIf = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($_POST['adfm_bw_interface'] ?? ''));
    if ($chosenIf !== '' && isset($ifdescrs[$chosenIf])) {
        if (!isset($user_settings['widgets']) || !is_array($user_settings['widgets'])) {
            $user_settings['widgets'] = [];
        }
        $customTitle = trim((string)($_POST['adfm_bw_title'] ?? ''));
        $ifLabel = (string)$ifdescrs[$chosenIf];
        $user_settings['widgets'][$thisWidgetKey] = [
            'interface' => $chosenIf,
            'descr' => $customTitle !== '' ? $customTitle : "Bandwidth - {$ifLabel}",
        ];
        if (function_exists('save_widget_settings') && !empty($_SESSION['Username'])) {
            save_widget_settings($_SESSION['Username'], $user_settings['widgets'], gettext('Updated ADFM Bandwidth widget settings.'));
        }
    }
    header('Location: /');
    exit(0);
}

$widgetCfg = (isset($user_settings['widgets'][$thisWidgetKey]) && is_array($user_settings['widgets'][$thisWidgetKey]))
    ? $user_settings['widgets'][$thisWidgetKey]
    : [];

$selectedIf = (string)($widgetCfg['interface'] ?? '');
if ($selectedIf === '' || !isset($ifdescrs[$selectedIf])) {
    $keys = array_keys($ifdescrs);
    $selectedIf = !empty($keys) ? (string)$keys[0] : 'wan';
}
$selectedDescr = (string)($ifdescrs[$selectedIf] ?? strtoupper($selectedIf));

$safeId = preg_replace('/[^a-zA-Z0-9_-]/', '_', $thisWidgetKey);
$footerId = isset($widget_panel_footer_id) ? (string)$widget_panel_footer_id : ('widget-' . $thisWidgetKey . '_panel-footer');
?>
<div class="adfm-chart-wrap" id="<?=$safeId?>_wrap" style="padding:8px 10px 10px 10px;">
    <svg id="<?=$safeId?>_svg" class="adfm-chart-svg" viewBox="0 0 420 165" preserveAspectRatio="xMidYMid meet" style="width:100%;height:auto;display:block;" role="img" aria-label="Bandwidth chart <?=htmlspecialchars($selectedDescr, ENT_QUOTES, 'UTF-8')?>">
        <g class="adfm-grid">
            <line x1="68" y1="12" x2="408" y2="12" stroke="rgba(148,163,184,0.28)" stroke-width="1"></line>
            <line x1="68" y1="43" x2="408" y2="43" stroke="rgba(148,163,184,0.28)" stroke-width="1"></line>
            <line x1="68" y1="74" x2="408" y2="74" class="adfm-zero-line" stroke="rgba(148,163,184,0.55)" stroke-width="1.2"></line>
            <line x1="68" y1="105" x2="408" y2="105" stroke="rgba(148,163,184,0.28)" stroke-width="1"></line>
            <line x1="68" y1="136" x2="408" y2="136" stroke="rgba(148,163,184,0.28)" stroke-width="1"></line>
        </g>
        <g class="adfm-axis-labels" font-size="10" fill="#94a3b8">
            <text id="<?=$safeId?>_max_in" x="62" y="16" text-anchor="end">—</text>
            <text id="<?=$safeId?>_mid_in" x="62" y="47" text-anchor="end">—</text>
            <text x="62" y="78" text-anchor="end">0 bps</text>
            <text id="<?=$safeId?>_mid_out" x="62" y="109" text-anchor="end">—</text>
            <text id="<?=$safeId?>_max_out" x="62" y="140" text-anchor="end">—</text>
            <text x="68" y="156" text-anchor="start">60s ago</text>
            <text x="238" y="156" text-anchor="middle">30s ago</text>
            <text x="408" y="156" text-anchor="end">Now</text>
        </g>
        <path id="<?=$safeId?>_in_area" class="adfm-area-in" fill="rgba(43,130,212,0.42)" stroke="none" d=""></path>
        <path id="<?=$safeId?>_in_line" class="adfm-line-in" fill="none" stroke="#3b82f6" stroke-width="1.8" stroke-linejoin="round" d=""></path>
        <path id="<?=$safeId?>_out_area" class="adfm-area-out" fill="rgba(245,158,11,0.42)" stroke="none" d=""></path>
        <path id="<?=$safeId?>_out_line" class="adfm-line-out" fill="none" stroke="#f59e0b" stroke-width="1.8" stroke-linejoin="round" d=""></path>
    </svg>
    <div class="adfm-chart-footer adfm-bw-stats" style="margin-top:6px;padding-top:6px;border-top:1px solid rgba(148,163,184,0.28);display:flex;align-items:center;justify-content:space-between;font-size:12px;gap:8px;flex-wrap:wrap;">
        <span class="adfm-if-pill" style="display:inline-block;padding:1px 6px;border-radius:3px;font-size:11px;font-weight:600;border:1px solid rgba(148,163,184,0.4);"><?=htmlspecialchars($selectedDescr, ENT_QUOTES, 'UTF-8')?></span>
        <span><span class="adfm-dot adfm-dot-in" style="display:inline-block;width:8px;height:8px;border-radius:2px;margin-right:3px;background:#3b82f6;vertical-align:middle;"></span> In: <strong id="<?=$safeId?>_in_val">0 bps</strong></span>
        <span><span class="adfm-dot adfm-dot-out" style="display:inline-block;width:8px;height:8px;border-radius:2px;margin-right:3px;background:#f59e0b;vertical-align:middle;"></span> Out: <strong id="<?=$safeId?>_out_val">0 bps</strong></span>
    </div>
</div>

<!-- Painel de configuração inline (aberto pela chave inglesa do card) -->
</div>
<div id="<?=htmlspecialchars($footerId, ENT_QUOTES, 'UTF-8')?>" class="panel-footer collapse">
    <form action="/" method="post" class="form-inline">
        <input type="hidden" name="adfm_bw_widgetkey" value="<?=htmlspecialchars($thisWidgetKey, ENT_QUOTES, 'UTF-8')?>">
        <div class="form-group" style="margin-right: 6px; border-bottom: 0; padding-bottom: 0;">
            <label for="<?=$safeId?>_if_sel" class="sr-only"><?=gettext('Interface')?></label>
            <select name="adfm_bw_interface" id="<?=$safeId?>_if_sel" class="form-control input-sm">
                <?php foreach ($ifdescrs as $ifKey => $ifLabel): ?>
                    <option value="<?=htmlspecialchars((string)$ifKey, ENT_QUOTES, 'UTF-8')?>" <?=($selectedIf === (string)$ifKey ? 'selected' : '')?>>
                        <?=htmlspecialchars($ifLabel . " ({$ifKey})", ENT_QUOTES, 'UTF-8')?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group" style="margin-right: 6px; border-bottom: 0; padding-bottom: 0;">
            <input type="text" name="adfm_bw_title" class="form-control input-sm" value="<?=htmlspecialchars((string)($widgetCfg['descr'] ?? "Bandwidth - {$selectedDescr}"), ENT_QUOTES, 'UTF-8')?>" placeholder="Título do card">
        </div>
        <button type="submit" class="btn btn-primary btn-xs">
            <i class="fa-solid fa-save"></i> <?=gettext('Salvar')?>
        </button>
    </form>

<script type="text/javascript">
//<![CDATA[
(function () {
    var cfgBtn = document.querySelector('#widget-' + <?=json_encode($thisWidgetKey)?> + ' a.config');
    if (cfgBtn) cfgBtn.classList.remove('hidden');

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
    var targetIf = <?=json_encode($selectedIf)?>;
    var maxPoints = 30;
    var inSamples = [];
    var outSamples = [];
    var prevTs = null;
    var prevIn = null;
    var prevOut = null;

    function fmtBps(bps) {
        if (bps >= 1e9) return (bps / 1e9).toFixed(2) + ' Gbps';
        if (bps >= 1e6) return (bps / 1e6).toFixed(2) + ' Mbps';
        if (bps >= 1e3) return (bps / 1e3).toFixed(1) + ' Kbps';
        return Math.round(bps) + ' bps';
    }

    function render() {
        var inArea = document.getElementById(id + '_in_area');
        var inLine = document.getElementById(id + '_in_line');
        var outArea = document.getElementById(id + '_out_area');
        var outLine = document.getElementById(id + '_out_line');
        if (!inArea || !inLine || !outArea || !outLine || inSamples.length < 2) return;

        var peak = 1000;
        for (var i = 0; i < inSamples.length; i++) {
            if (inSamples[i] > peak) peak = inSamples[i];
            if (outSamples[i] > peak) peak = outSamples[i];
        }
        peak = peak * 1.15;

        document.getElementById(id + '_max_in').textContent = fmtBps(peak);
        document.getElementById(id + '_mid_in').textContent = fmtBps(peak / 2);
        document.getElementById(id + '_mid_out').textContent = fmtBps(peak / 2);
        document.getElementById(id + '_max_out').textContent = fmtBps(peak);

        var x0 = 68, x1 = 408, yZero = 74, yHalf = 62;
        var span = maxPoints - 1;
        var offset = maxPoints - inSamples.length;
        var inPts = [], outPts = [];

        for (var j = 0; j < inSamples.length; j++) {
            var x = (x0 + ((offset + j) / span) * (x1 - x0)).toFixed(1);
            var yIn = (yZero - (inSamples[j] / peak) * yHalf).toFixed(1);
            var yOut = (yZero + (outSamples[j] / peak) * yHalf).toFixed(1);
            inPts.push([x, yIn]);
            outPts.push([x, yOut]);
        }

        var inD = 'M' + inPts.map(function (p) { return p[0] + ',' + p[1]; }).join(' L');
        var outD = 'M' + outPts.map(function (p) { return p[0] + ',' + p[1]; }).join(' L');

        inLine.setAttribute('d', inD);
        inArea.setAttribute('d', inD + ' L' + inPts[inPts.length - 1][0] + ',' + yZero + ' L' + inPts[0][0] + ',' + yZero + ' Z');
        outLine.setAttribute('d', outD);
        outArea.setAttribute('d', outD + ' L' + outPts[outPts.length - 1][0] + ',' + yZero + ' L' + outPts[0][0] + ',' + yZero + ' Z');
    }

    window.AdfmDashboardPoller.subscribe(function (data) {
        if (!data || !data.interfaces || !data.interfaces[targetIf]) return;
        var iface = data.interfaces[targetIf];
        var ts = Number(data.ts);
        var inB = Number(iface.inbytes);
        var outB = Number(iface.outbytes);

        if (prevTs !== null && ts > prevTs) {
            var dt = ts - prevTs;
            var inBps = Math.max(0, ((inB - prevIn) * 8) / dt);
            var outBps = Math.max(0, ((outB - prevOut) * 8) / dt);
            inSamples.push(inBps);
            outSamples.push(outBps);
            if (inSamples.length > maxPoints) {
                inSamples.shift();
                outSamples.shift();
            }
            var inValEl = document.getElementById(id + '_in_val');
            var outValEl = document.getElementById(id + '_out_val');
            if (inValEl) inValEl.textContent = fmtBps(inBps);
            if (outValEl) outValEl.textContent = fmtBps(outBps);
            render();
        }
        prevTs = ts;
        prevIn = inB;
        prevOut = outB;
    });
})();
//]]>
</script>
