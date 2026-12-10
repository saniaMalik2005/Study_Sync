<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/ApiToken.php';

require_login();

$userId = (int)$_SESSION['user_id'];
$model  = new ApiToken();

$newToken = $_SESSION['new_api_token'] ?? null;
unset($_SESSION['new_api_token']);

// Form submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf()) {
        set_flash('danger', 'Invalid form submission. Please try again.');
        redirect('ai-access.php');
    }

    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'create') {
            $name = trim($_POST['name'] ?? '');

            if ($name === '' || mb_strlen($name) > 60) {
                set_flash('danger', 'Give the token a name (up to 60 characters), for example "Claude Desktop".');
            } else {
                $created = $model->create($userId, $name);

                if ($created === null) {
                    set_flash('warning', 'You already have ' . ApiToken::MAX_PER_USER . ' tokens. Revoke one first.');
                } else {
                    $_SESSION['new_api_token'] = $created;
                    set_flash('success', 'Token created. Copy it now, it will not be shown again.');
                }
            }
        } elseif ($action === 'revoke') {
            if ($model->revoke((int)($_POST['id'] ?? 0), $userId)) {
                set_flash('success', 'Token revoked. Apps using it can no longer access your data.');
            } else {
                set_flash('warning', 'Token not found.');
            }
        }
    } catch (PDOException $ex) {
        error_log($ex->getMessage());
        set_flash('danger', 'Something went wrong, try again.');
    }

    redirect('ai-access.php');
}

// Load tokens
$tokens = [];
$loadError = false;

try {
    $tokens = $model->listForUser($userId);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $loadError = true;
}

// Claude Desktop config
$serverPath = __DIR__ . DIRECTORY_SEPARATOR . 'mcp-server' . DIRECTORY_SEPARATOR . 'studysync_server.py';

$config = [
    'mcpServers' => [
        'studysync' => [
            'command' => 'python',
            'args' => [$serverPath],
            'env' => [
                'STUDYSYNC_URL' => 'http://127.0.0.1' . BASE_URL,
                'STUDYSYNC_TOKEN' => $newToken ?? 'PASTE_YOUR_TOKEN_HERE',
            ],
        ],
    ],
];

$configJson = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

$pageTitle = 'AI Access';
$pageCss = 'ai-access.css';

require_once __DIR__ . '/includes/header.php';
?>

<div class="ai-access-page">

    <!-- Hero -->
    <section class="ai-access-hero">
        <div class="ai-hero-content">
            <div class="ai-hero-eyebrow">
                <span></span>
                STUDYSYNC INTEGRATION
            </div>

            <h1>Your study data.<br><span>AI-powered.</span></h1>

            <p>
                Connect your favorite AI assistant to StudySync.
                Let it help you manage assignments, subjects and deadlines securely.
            </p>

            <div class="ai-hero-tags">
                <span>✦ MCP Integration</span>
                <span>♧ Secure Access</span>
            </div>
        </div>

        <div class="ai-hero-art" aria-hidden="true">
            <div class="ai-orbit ai-orbit-one"></div>
            <div class="ai-orbit ai-orbit-two"></div>

            <div class="ai-core">
                <div class="ai-core-inner">✦</div>
            </div>

            <div class="ai-node ai-node-one">AI</div>
            <div class="ai-node ai-node-two">↗</div>
            <div class="ai-node ai-node-three">⌘</div>
        </div>
    </section>

    <!-- Intro -->
    <div class="ai-section-intro">
        <div>
            <span class="ai-section-kicker">CONNECTION CENTER</span>
            <h2>Manage your AI access</h2>
            <p>Create and manage secure tokens for your connected applications.</p>
        </div>
        <div class="ai-status-pill">
            <span></span> Protected access
        </div>
    </div>

    <?php if ($loadError): ?>
        <div class="ai-alert ai-alert-warning">
            <span>!</span>
            Could not load your tokens. Please try again.
        </div>
    <?php endif; ?>

    <!-- Newly created token -->
    <?php if ($newToken !== null): ?>
        <section class="ai-new-token-card">
            <div class="ai-new-token-heading">
                <div class="ai-success-icon">✓</div>
                <div>
                    <span class="ai-section-kicker">TOKEN CREATED</span>
                    <h2>Your new access token is ready!</h2>
                    <p>Copy and save it now. It will not be shown again.</p>
                </div>
            </div>

            <div class="ai-token-warning">
                <span>⚠</span>
                Treat this token like a password. Never share it publicly.
            </div>

            <label class="ai-field-label" for="newApiToken">Your secret token</label>

            <div class="ai-copy-field">
                <input
                    type="text"
                    id="newApiToken"
                    value="<?= e($newToken) ?>"
                    readonly
                    autocomplete="off"
                    aria-label="New API token"
                >
                <button type="button" class="ai-copy-btn" onclick="copyField('newApiToken', this)">
                    <span>▣</span> Copy token
                </button>
            </div>

            <div class="ai-config-heading">
                <div>
                    <h3>Claude Desktop configuration</h3>
                    <p>Your new token is already included below.</p>
                </div>
                <button
                    type="button"
                    class="ai-copy-config-btn"
                    onclick="copyText('<?= e(base64_encode($configJson)) ?>', this)"
                >
                    ▣ Copy config
                </button>
            </div>

            <pre class="ai-config-code"><?= e($configJson) ?></pre>

            <div class="ai-config-note">
                <span>i</span>
                Add this configuration to your Claude Desktop configuration file.
            </div>
        </section>
    <?php endif; ?>

    <!-- Main cards -->
    <div class="ai-access-grid">

        <!-- Create token -->
        <section class="ai-access-card ai-create-card">
            <div class="ai-card-heading">
                <div class="ai-card-icon purple">✦</div>
                <div>
                    <span class="ai-section-kicker">NEW CONNECTION</span>
                    <h2>Create a token</h2>
                    <p>Give an application permission to connect.</p>
                </div>
            </div>

            <form method="POST" action="<?= BASE_URL ?>/ai-access.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create">

                <div class="ai-form-field">
                    <label for="tokenName">Application name</label>
                    <input
                        type="text"
                        id="tokenName"
                        name="name"
                        maxlength="60"
                        placeholder="e.g. Claude Desktop"
                        required
                    >
                    <small>Choose a name so you can recognize this connection later.</small>
                </div>

                <button type="submit" class="ai-create-btn">
                    <span>＋</span> Create access token <span class="ai-btn-arrow">→</span>
                </button>
            </form>

            <div class="ai-limit-info">
                <div class="ai-limit-icon">♧</div>
                <div>
                    <strong>Token limit</strong>
                    <p>You can create up to <?= (int)ApiToken::MAX_PER_USER ?> tokens. Revoke an old one if you reach the limit.</p>
                </div>
            </div>
        </section>

        <!-- Permissions -->
        <section class="ai-access-card ai-permissions-card">
            <div class="ai-card-heading">
                <div class="ai-card-icon cyan">⌘</div>
                <div>
                    <span class="ai-section-kicker">ACCESS PERMISSIONS</span>
                    <h2>What AI can do</h2>
                    <p>Understand what connected apps are allowed to access.</p>
                </div>
            </div>

            <div class="ai-permission-list">
                <div class="ai-permission-item">
                    <span class="permission-check">✓</span>
                    <div>
                        <strong>Read your study data</strong>
                        <p>View subjects, assignments and deadlines.</p>
                    </div>
                </div>

                <div class="ai-permission-item">
                    <span class="permission-check">✓</span>
                    <div>
                        <strong>Help manage assignments</strong>
                        <p>Add assignments and change their status.</p>
                    </div>
                </div>

                <div class="ai-permission-item">
                    <span class="permission-check">✓</span>
                    <div>
                        <strong>Check study alerts</strong>
                        <p>See crunch-week alerts and study summaries.</p>
                    </div>
                </div>

                <div class="ai-permission-item denied">
                    <span class="permission-cross">×</span>
                    <div>
                        <strong>No destructive access</strong>
                        <p>Cannot delete your data or access other users' accounts and admin pages.</p>
                    </div>
                </div>
            </div>

            <div class="ai-approval-note">
                <span>ⓘ</span>
                Your AI app asks for your approval before it runs each tool.
            </div>
        </section>
    </div>

    <!-- Token management -->
    <section class="ai-access-card ai-token-list-card">
        <div class="ai-token-list-heading">
            <div class="ai-card-heading">
                <div class="ai-card-icon pink">⌑</div>
                <div>
                    <span class="ai-section-kicker">YOUR CONNECTIONS</span>
                    <h2>Active tokens</h2>
                    <p>Review your connected applications and revoke access whenever needed.</p>
                </div>
            </div>

            <div class="ai-token-count">
                <strong><?= count($tokens) ?></strong>
                <span>of <?= (int)ApiToken::MAX_PER_USER ?> tokens</span>
            </div>
        </div>

        <?php if (empty($tokens)): ?>
            <div class="ai-empty-state">
                <div class="ai-empty-icon">⌘</div>
                <h3>No connections yet</h3>
                <p>Your created API tokens will appear here.</p>
            </div>
        <?php else: ?>
            <div class="ai-token-table-wrap">
                <table class="ai-token-table">
                    <thead>
                        <tr>
                            <th>APPLICATION</th>
                            <th>TOKEN ENDING</th>
                            <th>CREATED</th>
                            <th>LAST USED</th>
                            <th class="ai-action-column">ACTION</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tokens as $t): ?>
                            <tr>
                                <td>
                                    <div class="ai-app-name">
                                        <span class="ai-app-icon">✦</span>
                                        <strong><?= e($t['name']) ?></strong>
                                    </div>
                                </td>

                                <td>
                                    <code class="ai-token-hint">••••<?= e($t['token_hint']) ?></code>
                                </td>

                                <td class="ai-date-cell">
                                    <?= e(date('d M Y', strtotime($t['created_at']))) ?>
                                </td>

                                <td class="ai-date-cell">
                                    <?php if ($t['last_used_at']): ?>
                                        <?= e(date('d M, g:i A', strtotime($t['last_used_at']))) ?>
                                    <?php else: ?>
                                        <span class="ai-never-used">Never used</span>
                                    <?php endif; ?>
                                </td>

                                <td class="ai-action-column">
                                    <form
                                        method="POST"
                                        action="<?= BASE_URL ?>/ai-access.php"
                                        onsubmit="return confirm('Revoke this token? Apps using it will stop working.');"
                                    >
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="revoke">
                                        <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">

                                        <button type="submit" class="ai-revoke-btn">
                                            Revoke
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- Security footer -->
    <div class="ai-security-footer">
        <div class="ai-security-symbol">♧</div>
        <div>
            <strong>Your data deserves protection.</strong>
            <p>Tokens are stored securely as hashes. You can revoke a token at any time to stop its access.</p>
        </div>
    </div>

</div>

<script>
function copyField(id, button) {
    const field = document.getElementById(id);

    if (!field) return;

    field.select();
    field.setSelectionRange(0, 99999);

    const fallback = document.execCommand('copy');

    if (fallback) {
        showCopied(button, '✓ Copied!');
    }
}

function copyText(encodedText, button) {
    const text = atob(encodedText);

    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(function () {
            showCopied(button, '✓ Copied!');
        }).catch(function () {
            fallbackCopy(text, button);
        });
    } else {
        fallbackCopy(text, button);
    }
}

function fallbackCopy(text, button) {
    const field = document.createElement('textarea');
    field.value = text;
    field.style.position = 'fixed';
    field.style.opacity = '0';

    document.body.appendChild(field);
    field.select();

    const copied = document.execCommand('copy');
    document.body.removeChild(field);

    if (copied) {
        showCopied(button, '✓ Copied!');
    }
}

function showCopied(button, message) {
    const original = button.innerHTML;
    button.innerHTML = message;

    setTimeout(function () {
        button.innerHTML = original;
    }, 1800);
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>