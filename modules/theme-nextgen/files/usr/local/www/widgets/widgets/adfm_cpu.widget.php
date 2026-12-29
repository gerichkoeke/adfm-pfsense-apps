<?php
/*
 * adfm_cpu.widget.php
 *
 * Card separado estilo FortiOS 7.4 para uso de CPU em tempo real (gráfico SVG).
 */

require_once('guiconfig.inc');

$safeId = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string)($widgetname ?? 'adfm_cpu-0'));
?>
<div class="adfm-chart-wrap" id="<?=$safeId?>_wrap">
    <svg id="<?=$safeId?>_svg" class="adfm-chart-svg" viewBox="0 0 360 135" preserveAspectRatio="none" role="img" aria-label="CPU usage chart">
        <g class="adfm-grid">
            <line x1="36" y1="10" x2="352" y2="10"></line>
            <line x1="36" y1="36" x2="352" y2="36"></line>
            <line x1="36" y1="62" x2="352" y2="62"></line>
            <line x1="36" y1="88" x2="352" y2="88"></line>
            <line x1="36" y1="114" x2="352" y2="114"></line>
        </g>
        <g class="adfm-axis-labels">
            <text x="30" y="13" text-anchor="end">100%</text>
            <text x="30" y="39" text-anchor="end">75%</text>
            <text x="30" y="65" text-anchor="end">50%</text>
            <text x="30" y="91" text-anchor="end">25%</text>
            <text x="30" y="117" text-anchor="end">0%</text>
            <text x="36" y="130" text-anchor="start">60s ago</text>
            <text x="194" y="130" text-anchor="middle">30s ago</text>
            <text x="352" y="130" text-anchor="end">Now</text>
        </g>
        <path id="<?=$safeId?>_area" class="adfm-area-cpu" d=""></path>
        <path id="<?=$safeId?>_line" class="adfm-line-cpu" d=""></path>
    </svg>
    <div class="adfm-chart-footer">
        <span><?=gettext('Current usage')?>: <strong id="<?=$safeId?>_val">—</strong></span>
        <span class="adfm-chart-meta" id="<?=$safeId?>_load">Load: —</span>
    </div>
</div>
<script type="text/javascript">
//<![CDATA[
(function () {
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
    var prevTotal = null;
    var prevIdle = null;

    function render() {
        var areaEl = document.getElementById(id + '_area');
        var lineEl = document.getElementById(id + '_line');
        if (!areaEl || !lineEl || samples.length < 2) return;

        var x0 = 36, x1 = 352, yTop = 10, yBot = 114;
        var span = maxPoints - 1;
        var offset = maxPoints - samples.length;
        var pts = [];

        for (var i = 0; i < samples.length; i++) {
            var v = Math.max(0, Math.min(100, samples[i]));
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
        if (!data || !data.cpu) return;
        var loadEl = document.getElementById(id + '_load');
        if (loadEl && data.cpu.load_avg) loadEl.textContent = 'Load: ' + data.cpu.load_avg;

        if (data.cpu.total === null || data.cpu.idle === null) return;
        if (prevTotal !== null && data.cpu.total > prevTotal) {
            var dt = data.cpu.total - prevTotal;
            var di = Math.max(0, data.cpu.idle - prevIdle);
            var pct = Math.max(0, Math.min(100, Math.round(((dt - di) / dt) * 100)));
            samples.push(pct);
            if (samples.length > maxPoints) samples.shift();
            var valEl = document.getElementById(id + '_val');
            if (valEl) valEl.textContent = pct + '%';
            render();
        }
        prevTotal = data.cpu.total;
        prevIdle = data.cpu.idle;
    });
})();
//]]>
</script>
