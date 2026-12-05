document.addEventListener('DOMContentLoaded', function () {

    const csrfToken = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    const baseUrl   = (document.querySelector('meta[name="base-url"]') || {}).content || '';

    // =====================================================
    //  Chart: shesh 7 diner focus minute
    // =====================================================
    const chartCanvas = document.getElementById('focusChart');

    if (chartCanvas && typeof Chart !== 'undefined') {
        let data = null;
        try { data = JSON.parse(chartCanvas.dataset.chart); } catch (e) { /* ignore */ }

        if (data) {
            const isDark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
            Chart.defaults.color       = isDark ? '#c3cae0' : '#4b5563';
            Chart.defaults.borderColor = isDark ? 'rgba(255, 255, 255, 0.08)' : 'rgba(0, 0, 0, 0.08)';

            new Chart(chartCanvas, {
                type: 'bar',
                data: {
                    labels: data.labels,
                    datasets: [{
                        label: 'Minutes',
                        data: data.values,
                        backgroundColor: '#818cf8',
                        borderRadius: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: { callbacks: { label: function (ctx) { return ctx.parsed.y + ' min'; } } }
                    },
                    scales: {
                        x: { grid: { display: false } },
                        y: { beginAtZero: true, ticks: { precision: 0 } }
                    }
                }
            });
        }
    } else if (chartCanvas) {
        const p = document.createElement('p');
        p.className = 'text-muted small mb-0';
        p.textContent = 'Chart could not be loaded. Check your internet connection and refresh.';
        chartCanvas.replaceWith(p);
    }

    // =====================================================
    //  Timer
    // =====================================================
    const app = document.getElementById('focusApp');
    if (!app) return;

    const KEY = 'studysync_focus';
    const CIRCUMFERENCE = 552.92;
    const originalTitle = document.title;

    const timeDisplay = document.getElementById('timeDisplay');
    const statusText  = document.getElementById('statusText');
    const ring        = document.getElementById('ringProgress');
    const minutesInput = document.getElementById('focusMinutes');
    const subjectSel  = document.getElementById('focusSubject');
    const startBtn    = document.getElementById('startBtn');
    const stopBtn     = document.getElementById('stopBtn');
    const messageBox  = document.getElementById('focusMessage');
    const presets     = document.querySelectorAll('.js-preset');

    let ticker = null;
    let finishing = false;

    // ----- localStorage (refresh dile timer hariye na jay) -----
    function loadState() {
        try { return JSON.parse(localStorage.getItem(KEY)); } catch (e) { return null; }
    }
    function saveState(state) {
        try { localStorage.setItem(KEY, JSON.stringify(state)); } catch (e) { /* ignore */ }
    }
    function clearState() {
        try { localStorage.removeItem(KEY); } catch (e) { /* ignore */ }
    }

    function pad(n) { return String(n).padStart(2, '0'); }

    function format(seconds) {
        return pad(Math.floor(seconds / 60)) + ':' + pad(seconds % 60);
    }

    function showMessage(type, text) {
        messageBox.className = 'small mt-3 text-' + type;
        messageBox.textContent = text;     // textContent: HTML hishebe chalbe na
    }

    function setRunningUi(running) {
        startBtn.classList.toggle('d-none', running);
        stopBtn.classList.toggle('d-none', !running);
        minutesInput.disabled = running;
        subjectSel.disabled = running;
        presets.forEach(function (b) { b.disabled = running; });
    }

    function showIdle() {
        const minutes = Math.min(180, Math.max(1, parseInt(minutesInput.value, 10) || 25));
        timeDisplay.textContent = format(minutes * 60);
        statusText.textContent = 'Ready';
        ring.style.strokeDashoffset = '0';
        document.title = originalTitle;
        setRunningUi(false);
    }

    function beep() {
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            const ctx = new Ctx();
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.frequency.value = 880;
            gain.gain.value = 0.08;
            osc.start();
            setTimeout(function () { osc.stop(); ctx.close(); }, 450);
        } catch (e) { /* sound na hole kichu na */ }
    }

    // ----- Server er sathe kothabarta -----
    async function call(payload) {
        const response = await fetch(baseUrl + '/api/focus.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
            body: JSON.stringify(payload)
        });

        let data = null;
        try { data = await response.json(); } catch (e) { /* JSON na hole */ }

        return { ok: response.ok, status: response.status, data: data };
    }

    // ----- Prottek ghonta ba 250ms por por ghor ghorano -----
    function tick() {
        const state = loadState();
        if (!state) {
            stopTicking();
            showIdle();
            return;
        }

        // Date.now() diye hishab: tab background e gele-o somoy thik thake
        const remainingMs = state.endAt - Date.now();
        if (remainingMs <= 0) {
            stopTicking();
            finish();
            return;
        }

        const total = state.minutes * 60000;
        const remainingSec = Math.ceil(remainingMs / 1000);

        timeDisplay.textContent = format(remainingSec);
        statusText.textContent = 'Focusing...';
        ring.style.strokeDashoffset = String(CIRCUMFERENCE * (1 - remainingMs / total));
        document.title = format(remainingSec) + ' | Focus';
    }

    function startTicking() {
        stopTicking();
        setRunningUi(true);
        tick();
        ticker = setInterval(tick, 250);
    }

    function stopTicking() {
        if (ticker) {
            clearInterval(ticker);
            ticker = null;
        }
    }

    // ----- Shuru -----
    async function start() {
        const minutes = parseInt(minutesInput.value, 10);

        if (!minutes || minutes < 1 || minutes > 180) {
            showMessage('danger', 'Choose between 1 and 180 minutes.');
            minutesInput.focus();
            return;
        }

        startBtn.disabled = true;
        showMessage('muted', '');

        try {
            const result = await call({
                action: 'start',
                minutes: minutes,
                subject_id: parseInt(subjectSel.value, 10) || 0
            });

            if (!result.ok || !result.data || !result.data.success) {
                throw new Error((result.data && result.data.message) || 'Something went wrong, try again.');
            }

            saveState({
                endAt: Date.now() + minutes * 60000,
                minutes: minutes
            });
            startTicking();
        } catch (error) {
            showMessage('danger', error.message);
        } finally {
            startBtn.disabled = false;
        }
    }

    // ----- Bondho (jomano hobe na) -----
    async function stop() {
        if (!confirm('Stop this session? Nothing will be saved.')) return;

        stopTicking();
        clearState();
        showIdle();
        showMessage('muted', 'Session stopped. Nothing was saved.');

        try { await call({ action: 'cancel' }); } catch (e) { /* server bhul korle-o somossa nei */ }
    }

    // ----- Sesh: server nije hishab kore jomabe -----
    async function finish() {
        if (finishing) return;
        finishing = true;
        statusText.textContent = 'Saving...';

        try {
            const result = await call({ action: 'finish' });

            if (result.ok && result.data && result.data.success) {
                clearState();
                beep();
                showMessage('success', result.data.message);
                setRunningUi(false);
                statusText.textContent = 'Done!';
                setTimeout(function () { window.location.reload(); }, 2000);
                return;
            }

            // Server er ghori ektu pechone: ar kichukkhon opekkha kore abar chesta
            if (result.status === 422 && result.data && result.data.remaining > 0) {
                const state = loadState();
                if (state) {
                    state.endAt = Date.now() + (result.data.remaining + 1) * 1000;
                    saveState(state);
                    finishing = false;
                    startTicking();
                    return;
                }
            }

            clearState();
            showIdle();
            showMessage('danger', (result.data && result.data.message) || 'Something went wrong, try again.');
        } catch (error) {
            clearState();
            showIdle();
            showMessage('danger', 'Could not reach the server. This session was not saved.');
        } finally {
            finishing = false;
        }
    }

    // ----- Button gulo -----
    startBtn.addEventListener('click', start);
    stopBtn.addEventListener('click', stop);

    presets.forEach(function (button) {
        button.addEventListener('click', function () {
            minutesInput.value = button.dataset.minutes;
            showIdle();
        });
    });

    minutesInput.addEventListener('input', function () {
        if (!loadState()) showIdle();
    });

    // ----- Page khulle: age theke timer cholchhe kina dekhi -----
    const saved = loadState();
    if (saved) {
        const late = Date.now() - saved.endAt;

        if (late <= 0) {
            minutesInput.value = saved.minutes;
            startTicking();                     // ekhono cholchhe, chalu rakhi
        } else if (late < 2 * 60 * 60 * 1000) {
            finish();                           // sesh hoye geche, jomate chai
        } else {
            clearState();                       // onek purono, felei dilam
            call({ action: 'cancel' }).catch(function () {});
            showIdle();
        }
    } else {
        showIdle();
    }
});