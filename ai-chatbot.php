
<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/Assignment.php';
require_once __DIR__ . '/classes/Subject.php';

require_login();

$assignmentModel = new Assignment();
$subjectModel = new Subject();

$userId = (int) $_SESSION['user_id'];
$today = date('Y-m-d');

if (!isset($_SESSION['studysync_chat'])) {
    $_SESSION['studysync_chat'] = [];
}

// HANDLE CHAT MESSAGE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['message'])) {

    header('Content-Type: application/json; charset=utf-8');

    $message = trim((string) $_POST['message']);

    if ($message === '') {
        echo json_encode(['reply' => 'Please enter a question.']);
        exit;
    }

    $text = strtolower($message);
    $reply = '';

    $filters = [
        'search' => '',
        'subject_id' => 0,
        'priority' => '',
        'status' => ''
    ];

    $allAssignments = [];
    $assignmentLoadFailed = false;

    try {
        $totalAssignments = (int) $assignmentModel->countFiltered(
            $userId,
            $filters
        );

        for ($offset = 0; $offset < $totalAssignments; $offset += 50) {
            $batch = $assignmentModel->getFiltered(
                $userId,
                $filters,
                50,
                $offset
            );

            if (!$batch) {
                break;
            }

            $allAssignments = array_merge($allAssignments, $batch);
        }

    } catch (Throwable $e) {
        error_log('Chatbot error: ' . $e->getMessage());
        $assignmentLoadFailed = true;
    }

    // OVERDUE ASSIGNMENTS
    if (preg_match('/overdue|late/', $text)) {

        if ($assignmentLoadFailed) {
            $reply = "Sorry, I couldn't load your assignments right now.";
        } else {

            $items = array_filter($allAssignments, function ($a) use ($today) {
                return ($a['status'] ?? '') !== 'completed'
                    && !empty($a['due_date'])
                    && $a['due_date'] < $today;
            });

            if (empty($items)) {
                $reply = "Great! You have no overdue assignments.";
            } else {
                $reply = "Your overdue assignments:\n\n";

                foreach ($items as $a) {
                    $reply .= "- " . ($a['title'] ?? 'Untitled') . "\n";
                    $reply .= "Subject: " . ($a['subject_name'] ?? 'No subject') . "\n";
                    $reply .= "Due: " . ($a['due_date'] ?? 'Unknown') . "\n\n";
                }
            }
        }

    // UPCOMING DEADLINES
    } elseif (preg_match('/upcoming|next 7 days/', $text)) {

        if ($assignmentLoadFailed) {
            $reply = "Sorry, I couldn't load your assignments right now.";
        } else {

            $endDate = date('Y-m-d', strtotime('+7 days'));

            $items = array_filter($allAssignments, function ($a) use ($today, $endDate) {
                return ($a['status'] ?? '') !== 'completed'
                    && !empty($a['due_date'])
                    && $a['due_date'] >= $today
                    && $a['due_date'] <= $endDate;
            });

            if (empty($items)) {
                $reply = "You have no upcoming deadlines in the next 7 days.";
            } else {
                $reply = "Your upcoming deadlines:\n\n";

                foreach ($items as $a) {
                    $reply .= "- " . ($a['title'] ?? 'Untitled') . "\n";
                    $reply .= "Subject: " . ($a['subject_name'] ?? 'No subject') . "\n";
                    $reply .= "Due: " . ($a['due_date'] ?? 'Unknown') . "\n\n";
                }
            }
        }

    // HIGH PRIORITY
    } elseif (preg_match('/high priority|priority high/', $text)) {

        if ($assignmentLoadFailed) {
            $reply = "Sorry, I couldn't load your assignments right now.";
        } else {

            $items = array_filter($allAssignments, function ($a) {
                return ($a['priority'] ?? '') === 'high'
                    && ($a['status'] ?? '') !== 'completed';
            });

            if (empty($items)) {
                $reply = "You have no incomplete high-priority assignments.";
            } else {
                $reply = "Your high-priority assignments:\n\n";

                foreach ($items as $a) {
                    $reply .= "- " . ($a['title'] ?? 'Untitled') . "\n";
                    $reply .= "Due: " . ($a['due_date'] ?? 'Unknown') . "\n\n";
                }
            }
        }

    // PENDING COUNT
    } elseif (preg_match('/how many.*pending|pending.*how many|count.*pending/', $text)) {

        if ($assignmentLoadFailed) {
            $reply = "Sorry, I couldn't load your assignments right now.";
        } else {

            $items = array_filter($allAssignments, function ($a) {
                return ($a['status'] ?? '') === 'pending';
            });

            $reply = "You have " . count($items) . " pending assignment(s).";
        }

    // SHOW ASSIGNMENTS
    } elseif (preg_match('/my assignments|show assignments|list assignments/', $text)) {

        if ($assignmentLoadFailed) {
            $reply = "Sorry, I couldn't load your assignments right now.";
        } elseif (empty($allAssignments)) {
            $reply = "You haven't added any assignments yet.";
        } else {

            $reply = "Your assignments:\n\n";

            foreach (array_slice($allAssignments, 0, 15) as $a) {
                $reply .= "- " . ($a['title'] ?? 'Untitled') . "\n";
                $reply .= "Subject: " . ($a['subject_name'] ?? 'No subject') . "\n";
                $reply .= "Priority: " . ($a['priority'] ?? 'unknown') . "\n";
                $reply .= "Status: " . ($a['status'] ?? 'unknown') . "\n";
                $reply .= "Due: " . ($a['due_date'] ?? 'Unknown') . "\n\n";
            }
        }

    // GREETING
    } elseif (preg_match('/hello|hi|hey/', $text)) {

        $reply = "Hello! Welcome to StudySync. What would you like to study today?";

    // ASSIGNMENT HELP
    } elseif (preg_match('/assignment/', $text)) {

        $reply = "Let's tackle your assignment!\n\n"
            . "1. Understand the requirements.\n"
            . "2. Break the task into smaller steps.\n"
            . "3. Start with the most important part.\n"
            . "4. Review your work before submission.\n\n"
            . "You've got this!";

    // STUDY PLAN
    } elseif (preg_match('/plan|routine|schedule/', $text)) {

        $reply = "Here's a simple study plan:\n\n"
            . "09:00 - 09:25 Focused study\n"
            . "09:25 - 09:30 Short break\n"
            . "09:30 - 09:55 Practice questions\n"
            . "09:55 - 10:05 Rest\n"
            . "10:05 - 10:30 Revision\n\n"
            . "Adjust the times to fit your day!";

    // EXAM HELP
    } elseif (preg_match('/exam/', $text)) {

        $reply = "Exam preparation tips:\n\n"
            . "- Make a topic checklist.\n"
            . "- Study difficult topics first.\n"
            . "- Practice past questions.\n"
            . "- Revise using short notes.\n"
            . "- Get enough rest before the exam.";

    // DEADLINES
    } elseif (preg_match('/deadline/', $text)) {

        if ($assignmentLoadFailed) {
            $reply = "I couldn't load your deadline data right now.";
        } else {

            $upcoming = array_filter($allAssignments, function ($a) use ($today) {
                return ($a['status'] ?? '') !== 'completed'
                    && !empty($a['due_date'])
                    && $a['due_date'] >= $today;
            });

            if (empty($upcoming)) {
                $reply = "You have no pending future deadlines.";
            } else {

                usort($upcoming, function ($a, $b) {
                    return strcmp(
                        $a['due_date'] ?? '',
                        $b['due_date'] ?? ''
                    );
                });

                $reply = "Your next deadlines:\n\n";

                foreach (array_slice($upcoming, 0, 10) as $a) {
                    $reply .= "- " . ($a['title'] ?? 'Untitled');
                    $reply .= " - " . ($a['due_date'] ?? 'Unknown') . "\n";
                }
            }
        }

    // NOTES
    } elseif (preg_match('/note|notes/', $text)) {

        $reply = "Great notes should be simple and organized!\n\n"
            . "- Use clear headings.\n"
            . "- Highlight key concepts.\n"
            . "- Write short explanations.\n"
            . "- Add examples where necessary.\n"
            . "- Review your notes regularly.";

    // MOTIVATION
    } elseif (preg_match('/motivat|tired/', $text)) {

        $reply = "Remember, progress is more important than perfection.\n\n"
            . "Start with just 10 minutes. One small step is still progress. You've got this!";

    // DEFAULT RESPONSE
    } else {

        $reply = "Thanks for asking!\n\n"
            . "I'm currently in StudySync Basic Assistant mode.\n\n"
            . "I can help you with:\n"
            . "- Your assignments\n"
            . "- Pending tasks\n"
            . "- Overdue assignments\n"
            . "- Upcoming deadlines\n"
            . "- High-priority assignments\n"
            . "- Study plans\n"
            . "- Exam preparation\n\n"
            . "For open-ended intelligent AI answers, an AI API is still required.";
    }

    $_SESSION['studysync_chat'][] = [
        'user' => $message,
        'assistant' => $reply
    ];

    echo json_encode(
        ['reply' => $reply],
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

// CLEAR CHAT
if (isset($_GET['clear'])) {
    $_SESSION['studysync_chat'] = [];
    header('Location: ai-chatbot.php');
    exit;
}

$pageTitle = 'AI Chatbot';
require_once __DIR__ . '/includes/header.php';
?>

<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/chatbot.css?v=<?= filemtime(__DIR__ . '/assets/css/chatbot.css') ?>">

<div class="chatbot-page">

    <div class="chatbot-topline">
        <div>
            <span class="chatbot-eyebrow">STUDYSYNC INTELLIGENCE</span>
            <h1>Your AI Study Assistant</h1>
            <p>Your personal space to plan, organize and stay ahead.</p>
        </div>

        <a href="<?= BASE_URL ?>/ai-chatbot.php?clear=1"
           class="chat-clear-top"
           onclick="return confirm('Are you sure you want to clear the chat?')">
            <span>↻</span> Clear conversation
        </a>
    </div>

    <div class="chatbot-layout">

        <div class="chatbot-main-card">

            <div class="chatbot-heading">
                <div class="bot-profile">
                    <div class="bot-avatar">
                        <span>✦</span>
                    </div>

                    <div>
                        <h2>StudySync Assistant</h2>
                        <div class="bot-status">
                            <span class="status-dot"></span>
                            Basic Assistant · Online
                        </div>
                    </div>
                </div>

                <div class="bot-heading-icon">✧</div>
            </div>

            <div class="chatbot-messages" id="chatMessages">

                <div class="message-row bot">
                    <div class="message-avatar">✦</div>

                    <div class="message-content">
                        <span class="message-author">StudySync Assistant</span>

                        <div class="chat-bubble">
                            Hello! Welcome to StudySync.

                            I can help you manage assignments, check deadlines, create study plans and prepare for exams.

                            What would you like help with today?
                        </div>

                        <span class="message-time">Your study companion</span>
                    </div>
                </div>

                <?php foreach ($_SESSION['studysync_chat'] as $chat): ?>

                    <div class="message-row user">
                        <div class="message-content">
                            <span class="message-author">You</span>

                            <div class="chat-bubble"><?= htmlspecialchars($chat['user'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
                        </div>

                        <div class="message-avatar user-avatar">S</div>
                    </div>

                    <div class="message-row bot">
                        <div class="message-avatar">✦</div>

                        <div class="message-content">
                            <span class="message-author">StudySync Assistant</span>

                            <div class="chat-bubble"><?= htmlspecialchars($chat['assistant'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                    </div>

                <?php endforeach; ?>

                <div id="typingIndicator" class="message-row bot typing-row" hidden>
                    <div class="message-avatar">✦</div>
                    <div class="typing-bubble">
                        <span></span><span></span><span></span>
                    </div>
                </div>

            </div>

            <div class="chatbot-suggestion-area">
                <div class="suggestion-heading">
                    <span>✧</span> QUICK PROMPTS
                </div>

                <div class="chatbot-suggestions">
                    <button type="button" onclick="sendSuggestion('Show my assignments')">
                        <span>▤</span> My assignments
                    </button>

                    <button type="button" onclick="sendSuggestion('Show overdue assignments')">
                        <span>◷</span> Overdue tasks
                    </button>

                    <button type="button" onclick="sendSuggestion('Show upcoming deadlines')">
                        <span>⌁</span> Upcoming deadlines
                    </button>

                    <button type="button" onclick="sendSuggestion('Create a study plan')">
                        <span>✧</span> Study plan
                    </button>

                    <button type="button" onclick="sendSuggestion('Give me exam preparation tips')">
                        <span>▣</span> Exam tips
                    </button>
                </div>
            </div>

            <form class="chatbot-input-area" id="chatForm">

                <div class="input-icon">✧</div>

                <input
                    type="text"
                    id="chatInput"
                    name="message"
                    placeholder="Ask about assignments, deadlines or study plans..."
                    autocomplete="off"
                    required
                >

                <button type="submit" class="chatbot-send" id="sendButton">
                    <span>Send</span>
                    <span class="send-icon">➤</span>
                </button>

            </form>

            <div class="chatbot-footer-note">
                <span>✦</span>
                StudySync Basic Assistant · Your productivity partner
            </div>

        </div>

        <aside class="chatbot-sidebar">

            <div class="sidebar-card assistant-info">
                <div class="sidebar-icon">✧</div>
                <h3>Study smarter.</h3>
                <p>Stay organized, manage your workload and make every study session count.</p>
                <div class="sidebar-decoration">✦</div>
            </div>

            <div class="sidebar-card">
                <h3>What I can help with</h3>

                <div class="capability-item">
                    <span class="capability-icon violet">▤</span>
                    <div>
                        <strong>Assignments</strong>
                        <small>View and organize your tasks</small>
                    </div>
                </div>

                <div class="capability-item">
                    <span class="capability-icon cyan">◷</span>
                    <div>
                        <strong>Deadlines</strong>
                        <small>Track upcoming and overdue work</small>
                    </div>
                </div>

                <div class="capability-item">
                    <span class="capability-icon pink">✧</span>
                    <div>
                        <strong>Study planning</strong>
                        <small>Build a productive routine</small>
                    </div>
                </div>

                <div class="capability-item">
                    <span class="capability-icon green">✓</span>
                    <div>
                        <strong>Exam preparation</strong>
                        <small>Get useful revision tips</small>
                    </div>
                </div>
            </div>

            <div class="sidebar-card tip-card">
                <span class="tip-label">A LITTLE REMINDER</span>
                <p>"Small progress every day adds up to big results."</p>
                <span class="tip-star">✦</span>
            </div>

        </aside>

    </div>
</div>

<script>
const chatForm = document.getElementById('chatForm');
const chatInput = document.getElementById('chatInput');
const chatMessages = document.getElementById('chatMessages');
const sendButton = document.getElementById('sendButton');
const typingIndicator = document.getElementById('typingIndicator');

function scrollChat() {
    chatMessages.scrollTop = chatMessages.scrollHeight;
}

function addMessage(message, type) {
    const row = document.createElement('div');
    row.className = 'message-row ' + type;

    if (type === 'bot') {
        const avatar = document.createElement('div');
        avatar.className = 'message-avatar';
        avatar.textContent = '✦';
        row.appendChild(avatar);
    }

    const content = document.createElement('div');
    content.className = 'message-content';

    const author = document.createElement('span');
    author.className = 'message-author';
    author.textContent = type === 'user' ? 'You' : 'StudySync Assistant';

    const bubble = document.createElement('div');
    bubble.className = 'chat-bubble';
    bubble.textContent = message;

    content.appendChild(author);
    content.appendChild(bubble);
    row.appendChild(content);

    if (type === 'user') {
        const avatar = document.createElement('div');
        avatar.className = 'message-avatar user-avatar';
        avatar.textContent = 'S';
        row.appendChild(avatar);
    }

    chatMessages.insertBefore(row, typingIndicator);
    scrollChat();
}

async function sendMessage(message) {

    message = message.trim();

    if (!message || sendButton.disabled) return;

    addMessage(message, 'user');

    chatInput.value = '';
    sendButton.disabled = true;
    sendButton.querySelector('span:first-child').textContent = 'Sending';
    typingIndicator.hidden = false;

    scrollChat();

    const formData = new FormData();
    formData.append('message', message);

    try {
        const response = await fetch('ai-chatbot.php', {
            method: 'POST',
            body: formData
        });

        const data = await response.json();

        if (!response.ok || !data.reply) {
            throw new Error('Invalid server response');
        }

        typingIndicator.hidden = true;
        addMessage(data.reply, 'bot');

    } catch (error) {
        typingIndicator.hidden = true;

        addMessage(
            'Sorry, something went wrong. Please refresh the page and try again.',
            'bot'
        );

        console.error(error);

    } finally {
        sendButton.disabled = false;
        sendButton.querySelector('span:first-child').textContent = 'Send';
        chatInput.focus();
        scrollChat();
    }
}

chatForm.addEventListener('submit', function(event) {
    event.preventDefault();
    sendMessage(chatInput.value);
});

function sendSuggestion(message) {
    sendMessage(message);
}

scrollChat();
</script>

</body>
</html>
