<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/ApiToken.php';

require_login();

$userId = (int)$_SESSION['user_id'];
$model  = new ApiToken();

// Notun token ekbar-i dekhano hoy: dekhar sathe sathe muche felo
$newToken = $_SESSION['new_api_token'] ?? null;
unset($_SESSION['new_api_token']);

// ---------- Form submit ----------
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

// ---------- Data ane ----------
$tokens    = [];
$loadError = false;

try {
    $tokens = $model->listForUser($userId);
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    $loadError = true;
}

// Claude Desktop er config (notun token thakle tar sathe bhore deya hoy)
$serverPath = __DIR__ . DIRECTORY_SEPARATOR . 'mcp-server' . DIRECTORY_SEPARATOR . 'studysync_server.py';
$config = [
    'mcpServers' => [
        'studysync' => [
            'command' => 'python',
            'args'    => [$serverPath],
            'env'     => [
                'STUDYSYNC_URL'   => 'http://127.0.0.1' . BASE_URL,
                'STUDYSYNC_TOKEN' => $newToken ?? 'PASTE_YOUR_TOKEN_HERE',
            ],
        ],
    ],
];
$configJson = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

$pageTitle = 'AI access';
require_once __DIR__ . '/includes/header.php';
?>

<div class="mb-4">
    <h2 class="mb-0">AI access</h2>
    <p class="text-muted mb-0">Let an AI app such as Claude Desktop read and update your StudySync data through MCP.</p>
</div>

<?php if ($loadError): ?>
    <div class="alert alert-warning">Could not load your tokens. Please try again.</div>
<?php endif; ?>

<?php if ($newToken !== null): ?>
    <div class="card mb-4 border border-success">
        <div class="card-body p-4">
            <h5 class="card-title"><i class="bi bi-key-fill me-1"></i>Your new token</h5>
            <p class="text-muted small">
                Copy it now. For safety only a hash is stored, so it cannot be shown again.
                Treat it like a password.
            </p>
            <input type="text" class="form-control mb-3" value="<?= e($newToken) ?>" readonly onclick="this.select()"
                   aria-label="New API token">

            <h6>Claude Desktop config (already filled in)</h6>
            <pre class="p-3 rounded border small mb-0" style="white-space: pre-wrap;"><?= e($configJson) ?></pre>
        </div>
    </div>
<?php endif; ?>

<div class="row g-4">

    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-body p-4">
                <h5 class="card-title mb-3">Create a token</h5>

                <form method="POST" action="<?= BASE_URL ?>/ai-access.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create">

                    <div class="mb-3">
                        <label for="tokenName" class="form-label">Name</label>
                        <input type="text" class="form-control" id="tokenName" name="name" maxlength="60"
                               placeholder="e.g. Claude Desktop" required>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-plus-lg me-1"></i>Create token
                    </button>
                </form>

                <hr>
                <h6>What the AI can and cannot do</h6>
                <ul class="small text-muted mb-0">
                    <li>Can: read your subjects, assignments and deadlines</li>
                    <li>Can: see crunch-week alerts, add an assignment, change a status</li>
                    <li>Cannot: delete anything, see other users, or open admin pages</li>
                    <li>Your AI app asks for your approval before it runs each tool</li>
                </ul>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-body p-4">
                <h5 class="card-title mb-3">Your tokens (<?= count($tokens) ?> of <?= (int)ApiToken::MAX_PER_USER ?>)</h5>

                <?php if (empty($tokens)): ?>
                    <p class="text-muted mb-0">No tokens yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Ends with</th>
                                    <th>Created</th>
                                    <th>Last used</th>
                                    <th class="text-end"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($tokens as $t): ?>
                                    <tr>
                                        <td class="fw-semibold"><?= e($t['name']) ?></td>
                                        <td><code>...<?= e($t['token_hint']) ?></code></td>
                                        <td class="text-nowrap"><?= e(date('d M Y', strtotime($t['created_at']))) ?></td>
                                        <td class="text-nowrap">
                                            <?= $t['last_used_at'] ? e(date('d M, g:i A', strtotime($t['last_used_at']))) : 'Never' ?>
                                        </td>
                                        <td class="text-end">
                                            <form method="POST" action="<?= BASE_URL ?>/ai-access.php"
                                                  onsubmit="return confirm('Revoke this token? Apps using it will stop working.');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="revoke">
                                                <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Revoke</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>