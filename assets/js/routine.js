document.addEventListener('DOMContentLoaded', function () {

    const csrfToken = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    const baseUrl   = (document.querySelector('meta[name="base-url"]') || {}).content || '';

    // Chhoto helper: element banay, lekha textContent e (HTML hishebe chalbe na)
    function make(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    // =====================================================
    //  Routine banano form: submit er age check
    // =====================================================
    const routineForm = document.getElementById('routineForm');

    if (routineForm) {
        routineForm.addEventListener('submit', function (event) {
            let valid = true;

            const title = document.getElementById('routine_title');
            const time  = document.getElementById('routine_time');
            const error = document.getElementById('daysError');
            const days  = routineForm.querySelectorAll('input[name="days[]"]:checked');

            title.classList.remove('is-invalid');
            time.classList.remove('is-invalid');
            error.classList.add('d-none');

            if (title.value.trim() === '') {
                title.classList.add('is-invalid');
                valid = false;
            }
            if (time.value === '') {
                time.classList.add('is-invalid');
                valid = false;
            }
            if (days.length === 0) {
                error.classList.remove('d-none');
                valid = false;
            }

            if (!valid) {
                event.preventDefault();
            }
        });
    }

    // =====================================================
    //  Ajker checklist: tik dile Fetch diye save
    // =====================================================
    const app = document.getElementById('routineApp');
    if (!app) return;

    const date      = app.dataset.date;
    const leftLabel = app.dataset.leftLabel || 'Still to do';
    const toggles   = app.querySelectorAll('.js-routine-toggle');
    const message   = document.getElementById('routineMessage');

    const percentText = document.getElementById('percentText');
    const doneCount   = document.getElementById('doneCount');
    const totalCount  = document.getElementById('totalCount');
    const bar         = document.getElementById('routineBar');
    const progress    = document.getElementById('routineProgress');
    const verdict     = document.getElementById('routineVerdict');
    const leftList    = document.getElementById('leftList');
    const leftEmpty   = document.getElementById('leftEmpty');

    function showMessage(type, text) {
        if (!message) return;
        message.className = 'small mt-3 text-' + type;
        message.textContent = text;
    }

    function verdictFor(percent) {
        if (percent >= 100) return 'Perfect day! Everything on your list is done.';
        if (percent >= 70)  return 'Great day. Just a few things left.';
        if (percent >= 40)  return 'A decent start. Pick one thing and finish it.';
        return 'Tough days happen. Tomorrow is a fresh start.';
    }

    // Shob tik dekhe sarangsho notun kore banai (page reload chhara)
    function updateSummary() {
        let done = 0;
        const total = toggles.length;

        if (leftList) leftList.replaceChildren();

        toggles.forEach(function (box) {
            if (box.checked) {
                done++;
                return;
            }
            if (!leftList) return;

            const row  = make('li', 'd-flex justify-content-between gap-2 py-1');
            const name = make('span');
            name.appendChild(make('i', 'bi bi-circle me-2 text-muted'));
            name.appendChild(document.createTextNode(box.dataset.title));
            row.appendChild(name);
            row.appendChild(make('span', 'text-muted small text-nowrap', box.dataset.time));
            leftList.appendChild(row);
        });

        const percent = total > 0 ? Math.round(done / total * 100) : 0;

        if (percentText) percentText.textContent = percent + '%';
        if (doneCount)   doneCount.textContent = String(done);
        if (totalCount)  totalCount.textContent = String(total);
        if (bar)         bar.style.width = percent + '%';
        if (progress)    progress.setAttribute('aria-valuenow', String(percent));
        if (verdict)     verdict.textContent = verdictFor(percent);
        if (leftEmpty)   leftEmpty.classList.toggle('d-none', done !== total);
    }

    async function save(itemId, checked) {
        const response = await fetch(baseUrl + '/api/routine.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify({ action: 'toggle', item_id: itemId, date: date, done: checked })
        });

        let data = null;
        try { data = await response.json(); } catch (e) { /* JSON na hole */ }

        if (!response.ok || !data || !data.success) {
            throw new Error((data && data.message) || 'Something went wrong, try again.');
        }
    }

    toggles.forEach(function (box) {
        box.addEventListener('change', async function () {
            const row     = box.closest('li');
            const spinner = row.querySelector('.js-routine-spinner');
            const checked = box.checked;

            box.disabled = true;
            spinner.classList.remove('d-none');     // loading shuru

            try {
                await save(parseInt(box.dataset.id, 10), checked);
                updateSummary();
                showMessage('muted', '');
            } catch (error) {
                box.checked = !checked;             // save na hole ager obosthay phire jai
                showMessage('danger', error.message);
            } finally {
                box.disabled = false;
                spinner.classList.add('d-none');    // loading shesh
            }
        });
    });
});