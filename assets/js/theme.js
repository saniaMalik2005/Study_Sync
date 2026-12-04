document.addEventListener('DOMContentLoaded', function () {

    const button = document.getElementById('themeToggle');
    if (!button) return;

    const root      = document.documentElement;
    const csrfToken = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    const baseUrl   = (document.querySelector('meta[name="base-url"]') || {}).content || '';

    button.addEventListener('click', async function () {
        const previous = root.getAttribute('data-bs-theme') || 'dark';
        const next     = previous === 'dark' ? 'light' : 'dark';

        root.setAttribute('data-bs-theme', next);   // sathe sathe bodle dei
        button.disabled = true;

        try {
            const response = await fetch(baseUrl + '/api/theme.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken
                },
                body: JSON.stringify({ theme: next })
            });

            if (!response.ok) {
                throw new Error('Could not save theme');
            }

            // Chart er lekhar rong bodlate hole page notun kore load kori
            if (document.getElementById('statusChart') || document.getElementById('subjectChart')) {
                window.location.reload();
            }
        } catch (error) {
            root.setAttribute('data-bs-theme', previous);   // save na hole ager obosthay phire jai
        } finally {
            button.disabled = false;
        }
    });
});