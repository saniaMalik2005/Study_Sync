
document.addEventListener('DOMContentLoaded', function () {

    const csrfToken = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    const baseUrl   = (document.querySelector('meta[name="base-url"]') || {}).content || '';

    function make(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    // Routine form validation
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

            if (!valid) event.preventDefault();
        });
    }

    // Routine checklist
    const app = document.getElementById('routineApp');
    if (!app) return;

    const date      = app.dataset.date;
    const toggles   = app.querySelectorAll('.js-routine-toggle');
    const message   = document.getElementById('routineMessage');

    const percentText   = document.getElementById('percentText');
    const summaryPercent = document.getElementById('summaryPercent');

    const doneCount    = document.getElementById('doneCount');
    const summaryDone  = document.getElementById('summaryDone');
    const totalCount   = document.getElementById('totalCount');

    const bar        = document.getElementById('routineBar');
    const progress   = document.getElementById('routineProgress');
    const verdict    = document.getElementById('routineVerdict');
    const leftList   = document.getElementById('leftList');
    const leftEmpty  = document.getElementById('leftEmpty');

    function showMessage(type, text) {
        if (!message) return;
        message.className = 'routine-message small text-' + type;
        message.textContent = text;
    }

    function verdictFor(percent) {
        if (percent >= 100) return 'Perfect day! Everything on your list is done.';
        if (percent >= 70) return 'Great day. Just a few things left.';
        if (percent >= 40) return 'A decent start. Pick one thing and finish it.';
        return 'Tough days happen. Tomorrow is a fresh start.';
    }

    // Update all progress information without reloading
    function updateSummary() {
        let done = 0;
        const total = toggles.length;

        if (leftList) leftList.replaceChildren();

        toggles.forEach(function (box) {
            const task = box.closest('.routine-task');

            if (box.checked) {
                done++;
                if (task) task.classList.add('is-done');
                return;
            }

            if (task) task.classList.remove('is-done');

            if (!leftList) return;

            const row = make('li', 'd-flex justify-content-between gap-2');
            const name = make('span');

            name.appendChild(make('i', 'bi bi-circle me-2'));
            name.appendChild(document.createTextNode(box.dataset.title));

            row.appendChild(name);
            row.appendChild(
                make('small', '', box.dataset.time)
            );

            leftList.appendChild(row);
        });

        const percent = total > 0 ? Math.round(done / total * 100) : 0;

        if (percentText) percentText.textContent = percent + '%';
        if (summaryPercent) summaryPercent.textContent = percent + '%';

        if (doneCount) doneCount.textContent = String(done);
        if (summaryDone) summaryDone.textContent = String(done);
        if (totalCount) totalCount.textContent = String(total);

        if (bar) bar.style.width = percent + '%';

        if (progress) {
            progress.setAttribute('aria-valuenow', String(percent));
        }

        if (verdict) verdict.textContent = verdictFor(percent);

        if (leftEmpty) {
            leftEmpty.classList.toggle('d-none', done !== total);
        }
    }

    async function save(itemId, checked) {
        const response = await fetch(baseUrl + '/api/routine.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify({
                action: 'toggle',
                item_id: itemId,
                date: date,
                done: checked
            })
        });

        let data = null;

        try {
            data = await response.json();
        } catch (e) {
            // Invalid JSON response
        }

        if (!response.ok || !data || !data.success) {
            throw new Error(
                (data && data.message) || 'Something went wrong, try again.'
            );
        }
    }

    toggles.forEach(function (box) {
        box.addEventListener('change', async function () {
            const row = box.closest('li');
            const spinner = row.querySelector('.js-routine-spinner');
            const checked = box.checked;

            box.disabled = true;

            if (spinner) spinner.classList.remove('d-none');

            try {
                await save(parseInt(box.dataset.id, 10), checked);

                updateSummary();
                showMessage('success', 'Your progress has been saved.');

            } catch (error) {
                box.checked = !checked;

                const task = box.closest('.routine-task');
                if (task) {
                    task.classList.toggle('is-done', !checked);
                }

                showMessage('danger', error.message);

            } finally {
                box.disabled = false;

                if (spinner) spinner.classList.add('d-none');
            }
        });
    });

});
