document.addEventListener('DOMContentLoaded', function () {

    const statusCanvas  = document.getElementById('statusChart');
    const subjectCanvas = document.getElementById('subjectChart');

    // Ei page e chart na thakle kichu korar nei
    if (!statusCanvas && !subjectCanvas) return;

    const colors = {
        pending:     '#94a3b8',
        in_progress: '#22d3ee',
        completed:   '#34d399'
    };

    // Chart er jaygay lekha dekhai (jemon internet na thakle)
    function showFallback(canvas, message) {
        const p = document.createElement('p');
        p.className = 'text-muted small mb-0';
        p.textContent = message;
        canvas.replaceWith(p);
    }

    // Canvas er data-chart attribute theke JSON pora
    function readData(canvas) {
        try {
            return JSON.parse(canvas.dataset.chart);
        } catch (e) {
            return null;
        }
    }

    // Chart.js CDN theke na ashle (internet nei) bujhiye dibo
    if (typeof Chart === 'undefined') {
        [statusCanvas, subjectCanvas].forEach(function (canvas) {
            if (canvas) {
                showFallback(canvas, 'Chart could not be loaded. Check your internet connection and refresh.');
            }
        });
        return;
    }

    // Dark / light onujayi lekha ar grid er rong
    const isDark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
    Chart.defaults.color       = isDark ? '#c3cae0' : '#4b5563';
    Chart.defaults.borderColor = isDark ? 'rgba(255, 255, 255, 0.08)' : 'rgba(0, 0, 0, 0.08)';
    Chart.defaults.font.family = "'Inter', system-ui, sans-serif";

    // ---------- Doughnut: status onujayi ----------
    if (statusCanvas) {
        const data = readData(statusCanvas);

        if (!data) {
            showFallback(statusCanvas, 'Chart data is not available.');
        } else {
            new Chart(statusCanvas, {
                type: 'doughnut',
                data: {
                    labels: data.labels,
                    datasets: [{
                        data: data.values,
                        backgroundColor: [colors.pending, colors.in_progress, colors.completed],
                        borderColor: isDark ? '#141a2e' : '#ffffff',
                        borderWidth: 3
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '68%',
                    plugins: { legend: { position: 'bottom' } }
                }
            });
        }
    }

    // ---------- Stacked bar: subject onujayi ----------
    if (subjectCanvas) {
        const data = readData(subjectCanvas);

        if (!data) {
            showFallback(subjectCanvas, 'Chart data is not available.');
        } else {
            new Chart(subjectCanvas, {
                type: 'bar',
                data: {
                    labels: data.labels,
                    datasets: [
                        { label: 'Pending',     data: data.pending,     backgroundColor: colors.pending,     borderRadius: 4 },
                        { label: 'In Progress', data: data.in_progress, backgroundColor: colors.in_progress, borderRadius: 4 },
                        { label: 'Completed',   data: data.completed,   backgroundColor: colors.completed,   borderRadius: 4 }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        x: { stacked: true, grid: { display: false } },
                        y: { stacked: true, beginAtZero: true, ticks: { precision: 0 } }
                    },
                    plugins: { legend: { position: 'bottom' } }
                }
            });
        }
    }
});