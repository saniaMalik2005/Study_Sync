
document.addEventListener('DOMContentLoaded', function () {
    const grid = document.getElementById('calGrid');
    if (!grid) return;

    const baseUrl = (document.querySelector('meta[name="base-url"]') || {}).content || '';
    const titleBox = document.getElementById('dayTitle');
    const bodyBox = document.getElementById('dayBody');
    const cells = grid.querySelectorAll('.calendar-day');

    let data = {};
    try {
        data = JSON.parse(grid.dataset.days) || {};
    } catch (e) {
        data = {};
    }

    const statusLabel = {
        pending: 'Pending',
        in_progress: 'In progress',
        completed: 'Completed'
    };

    const priorityClass = {
        high: 'bg-danger',
        medium: 'bg-warning text-dark',
        low: 'bg-secondary'
    };

    function make(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    function niceDate(iso) {
        const p = iso.split('-');
        const d = new Date(
            parseInt(p[0], 10),
            parseInt(p[1], 10) - 1,
            parseInt(p[2], 10)
        );

        return d.toLocaleDateString('en-GB', {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric'
        });
    }

    function sectionTitle(text) {
        return make('h6', 'text-uppercase small text-muted mt-3 mb-2', text);
    }

    function render(iso) {
        titleBox.textContent = niceDate(iso);
        bodyBox.replaceChildren();
        bodyBox.className = 'calendar-day-body';

        const day = data[iso] || {};
        const assignments = day.a || [];
        const sessions = day.s || [];

        if (assignments.length === 0 && sessions.length === 0) {
            const empty = make('div', 'calendar-empty');
            empty.appendChild(make('i', 'bi bi-calendar2-check'));
            empty.appendChild(make('p', '', 'Nothing planned for this day.'));
            bodyBox.appendChild(empty);
            return;
        }

        if (assignments.length > 0) {
            bodyBox.appendChild(sectionTitle('Due (' + assignments.length + ')'));

            const list = make('ul', 'list-group list-group-flush');

            assignments.forEach(function (a) {
                const item = make(
                    'li',
                    'list-group-item px-0 d-flex flex-wrap justify-content-between align-items-start gap-2'
                );

                const left = make('div');
                const link = make('a', 'fw-semibold text-decoration-none', a.title);
                link.href = baseUrl + '/assignments.php?edit=' + encodeURIComponent(a.id);

                left.appendChild(link);
                left.appendChild(make('div', 'small text-muted', a.subject));

                const right = make('div', 'd-flex flex-wrap gap-1');

                right.appendChild(make(
                    'span',
                    'badge ' + (priorityClass[a.priority] || 'bg-secondary'),
                    a.priority.charAt(0).toUpperCase() + a.priority.slice(1)
                ));

                right.appendChild(make(
                    'span',
                    'badge ' + (a.status === 'completed' ? 'bg-success' : 'bg-secondary'),
                    statusLabel[a.status] || a.status
                ));

                if (a.overdue) {
                    right.appendChild(make('span', 'badge bg-danger', 'Overdue'));
                }

                item.appendChild(left);
                item.appendChild(right);
                list.appendChild(item);
            });

            bodyBox.appendChild(list);
        }

        if (sessions.length > 0) {
            bodyBox.appendChild(sectionTitle('Study sessions (' + sessions.length + ')'));

            const list = make('ul', 'list-group list-group-flush');

            sessions.forEach(function (s) {
                const item = make(
                    'li',
                    'list-group-item px-0 d-flex flex-wrap justify-content-between align-items-start gap-2'
                );

                const left = make('div');
                const link = make('a', 'fw-semibold text-decoration-none', s.title);

                link.href = baseUrl + '/study-planner.php?edit=' + encodeURIComponent(s.id);

                left.appendChild(link);
                left.appendChild(make('div', 'small text-muted', s.subject));

                item.appendChild(left);
                item.appendChild(make('span', 'badge bg-primary', s.start + ' - ' + s.end));

                list.appendChild(item);
            });

            bodyBox.appendChild(list);
        }
    }

    function select(cell) {
        cells.forEach(function (c) {
            c.classList.remove('is-selected');
            c.removeAttribute('aria-pressed');
        });

        cell.classList.add('is-selected');
        cell.setAttribute('aria-pressed', 'true');

        render(cell.dataset.date);
    }

    cells.forEach(function (cell) {
        cell.addEventListener('click', function () {
            select(cell);
        });
    });

    const todayCell = grid.querySelector('.calendar-day.is-today:not(.is-other)');

    if (todayCell) {
        select(todayCell);
    }
});
