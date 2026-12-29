<?php
/*
 * adfm_memory.widget.php
 *
 * Card separado estilo FortiOS 7.4 para uso de Memória em tempo real
 * (gráfico de área âmbar SVG). Atributos SVG inline garantem renderização
 * correta mesmo com CSS em cache ou tema nativo do pfSense.
 */

require_once('guiconfig.inc');

$safeId = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string)($widgetname ?? 'adfm_memory-0'));
?>
<div class="adfm-chart-wrap" id="<?=$safeId?>_wrap" style="padding:8px 10px 10px 10px;">
    <svg id="<?=$safeId?>_svg" class="adfm-chart-svg" viewBox="0 0 420 150" preserveAspectRatio="xMidYMid meet" style="width:100%;height:auto;display:block;" role="img" aria-label="Memory usage chart">
        <g class="adfm-grid">
            <line x1="42" y1="12" x2="408" y2="12" stroke="rgba(148,163,184,0.28)" stroke-width="1"></line>
            <line x1="42" y1="40" x2="408" y2="40" stroke="rgba(148,163,184,0.28)" stroke-width="1"></line>
            <line x1="42" y1="68" x2="408" y2="68" stroke="rgba(148,163,184,0.28)" stroke-width="1"></line>
            <line x1="42" y1="96" x2="408" y2="96" stroke="rgba(148,163,184,0.28)" stroke-width="1"></line>
            <line x1="42" y1="124" x2="408" y2="124" stroke="rgba(148,163,184,0.5)" stroke-width="1"></line>
        </g>
        <g class="adfm-axis-labels" font-size="10.5" fill="#94a3b8">
            <text x="36" y="16" text-anchor="end">100%</text>
            <text x="36" y="44" text-anchor="end">75%</text>
            <text x="36" y="72" text-anchor="end">50%</text>
            <text x="36" y="100" text-anchor="end">25%</text>
            <text x="36" y="128" text-anchor="end">0%</text>
            <text x="42" y="143" text-anchor="start">60s ago</text>
            <text x="225" y="143" text-anchor="middle">30s ago</text>
            <text x="408" y="143" text-anchor="end">Now</text>
        </g>
        <path id="<?=$safeId?>_area" class="adfm-area-mem" fill="rgba(245,158,11,0.55)" stroke="none" d=""></path>
        <path id="<?=$safeId?>_line" class="adfm-line-mem" fill="none" stroke="#f59e0b" stroke-width="2" stroke-linejoin="round" d=""></path>
    </svg>
    <div class="adfm-chart-footer" style="margin-top:6px;padding-top:6px;border-top:1px solid rgba(148,163,184,0.28);display:flex;align-items:center;justify-content:space-between;font-size:12px;gap:8px;flex-wrap:wrap;">
        <span><?=gettext('Current usage')?>: <strong id="<?=$safeId?>_val">—</strong></span>
        <span class="adfm-chart-meta" id="<?=$safeId?>_states">States: —</span>
    </div>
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
    var maxPoints = 30;
    var samples = [];

    function render() {
        var areaEl = document.getElementById(id + '_area');
        var lineEl = document.getElementById(id + '_line');
        if (!areaEl || !lineEl || samples.length === 0) return;

        var pts = [];
        var x0 = 42, x1 = 408, yTop = 12, yBot = 124;
        var span = maxPoints - 1;
        var list = samples.length === 1 ? [samples[0], samples[0]] : samples;
        var offset = maxPoints - list.length;

        for (var i = 0; i < list.length; i++) {
            var v = Math.max(0, Math.min(100, list[i]));
            var x = x0 + ((offset + i) / span) * (x1 - x0);
            var y = yBot - (v / 100) * (yBot - yTop);
            pts.push([x.toFixed(1), y.toFixed(1)]);
        }

        var lineD = 'M' + pts.map(function (p) { return p[0] + ',' + p[1]; }).join(' L');
        var areaD = lineD + ' L' + pts[pts.length - 1][0] + ',' + yBot + ' L' + pts[0][0] + ',' + yBot + ' Z';
        lineEl.setAttribute('d', lineD);
        areaEl.setAttribute('d', areaD);
    }

    window.AdfmDashboardPoller.subscribe(function (data) {
        if (!data) return;
        if (data.states && data.states.text) {
            var stEl = document.getElementById(id + '_states');
            if (stEl) stEl.textContent = 'States: ' + data.states.text;
        }
        if (!data.memory || data.memory.percent === null) return;
        var pct = Math.max(0, Math.min(100, parseInt(data.memory.percent, 10)));
        samples.push(pct);
        if (samples.length > maxPoints) samples.shift();
        var valEl = document.getElementById(id + '_val');
        if (valEl) valEl.textContent = pct + '%';
        render();
    });
})();
//]]>
</script>
