(() => {
    'use strict';

    const API_URL = 'http://localhost/StudySync/api/mcp_bridge.php';
    const BRIDGE_URL = 'http://127.0.0.1:8765';

    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    if (!csrfMeta) return;

    const csrfToken = csrfMeta.content;

    let heartbeatTimer = null;
    let connecting = false;

    // Clear active MCP browser account
    async function clearBridge() {
        try {
            await fetch(`${BRIDGE_URL}/clear`, {
                method: 'POST',
                mode: 'cors',
                credentials: 'omit',
                cache: 'no-store',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({})
            });
        } catch (error) {
            // Listener unavailable; ticket expires automatically.
        }
    }

    // Connect current logged-in StudySync account
    async function connectBridge() {
        if (connecting) return;

        connecting = true;

        try {
            const response = await fetch(API_URL, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    'X-CSRF-Token': csrfToken
                }
            });

            if (!response.ok) {
                await clearBridge();
                return;
            }

            const result = await response.json();

            if (!result.success || !result.ticket) {
                await clearBridge();
                return;
            }

            const activation = await fetch(`${BRIDGE_URL}/activate`, {
                method: 'POST',
                mode: 'cors',
                credentials: 'omit',
                cache: 'no-store',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    ticket: result.ticket
                })
            });

            if (!activation.ok) {
                await clearBridge();
            }

        } catch (error) {
            await clearBridge();

        } finally {
            connecting = false;
        }
    }

    // Refresh browser authentication every 30 seconds
    function startHeartbeat() {
        connectBridge();

        heartbeatTimer = setInterval(() => {
            connectBridge();
        }, 30000);
    }

    function stopHeartbeat() {
        if (heartbeatTimer !== null) {
            clearInterval(heartbeatTimer);
            heartbeatTimer = null;
        }
    }

    // Clear MCP connection before StudySync logout
    document.addEventListener('click', async event => {
        const link = event.target.closest('a[href]');

        if (!link) return;

        const href = link.getAttribute('href') || '';

        if (/logout\.php(?:\?|$)/i.test(href)) {
            event.preventDefault();

            stopHeartbeat();

            await clearBridge();

            window.location.href = link.href;
        }
    });

    // Refresh connection when browser tab becomes active
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            connectBridge();
        }
    });

    startHeartbeat();

})();