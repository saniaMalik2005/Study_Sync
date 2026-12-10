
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

<style>
.chatbot-wrapper {
    max-width: 900px;
    margin: 35px auto;
    padding: 0 15px;
}

.chatbot-card {
    background: var(--card-bg, #ffffff);
    border-radius: 18px;
    overflow: hidden;
    box-shadow: 0 8px 30px rgba(0,0,0,0.08);
    border: 1px solid #e5e7eb;
}

.chatbot-heading {
    background: linear-gradient(135deg, #4f46e5, #7c3aed);
    color: white;
    padding: 22px 25px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.chatbot-heading h2 {
    margin: 0;
    font-size: 22px;
}

.chatbot-heading p {
    margin: 5px 0 0;
    font-size: 13px;
    opacity: 0.9;
}

.chatbot-status {
    font-size: 12px;
    background: rgba(255,255,255,0.18);
    padding: 7px 12px;
    border-radius: 30px;
}

.chatbot-messages {
    height: 440px;
    overflow-y: auto;
    padding: 22px;
    background: #f8fafc;
}

.chat-message {
    display: flex;
    margin-bottom: 18px;
}

.chat-message.user {
    justify-content: flex-end;
}

.chat-bubble {
    max-width: 80%;
    padding: 13px 17px;
    border-radius: 15px;
    font-size: 14px;
    line-height: 1.7;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.chat-message.bot .chat-bubble {
    background: white;
    color: #1f2937;
    border: 1px solid #e5e7eb;
    border-top-left-radius: 4px;
}

.chat-message.user .chat-bubble {
    background: #4f46e5;
    color: white;
    border-top-right-radius: 4px;
}

.chatbot-input-area {
    display: flex;
    gap: 10px;
    padding: 18px;
    background: white;
    border-top: 1px solid #e5e7eb;
}

.chatbot-input-area input {
    flex: 1;
    min-width: 0;
    border: 1px solid #d1d5db;
    border-radius: 30px;
    padding: 12px 18px;
    outline: none;
}

.chatbot-input-area input:focus {
    border-color: #4f46e5;
    box-shadow: 0 0 0 3px rgba(79,70,229,0.1);
}

.chatbot-send {
    border: none;
    background: #4f46e5;
    color: white;
    border-radius: 30px;
    padding: 11px 23px;
    cursor: pointer;
}

.chatbot-send:hover {
    background: #4338ca;
}

.chatbot-send:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

.chatbot-tools {
    padding: 12px 18px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.chatbot-tools small {
    color: #6b7280;
}

.chatbot-clear {
    color: #dc2626;
    text-decoration: none;
    font-size: 13px;
}

.chatbot-clear:hover {
    text-decoration: underline;
}

.chatbot-suggestions {
    padding: 0 18px 16px;
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.chatbot-suggestions button {
    border: 1px solid #c7d2fe;
    color: #4338ca;
    background: #eef2ff;
    padding: 7px 12px;
    border-radius: 20px;
    font-size: 12px;
    cursor: pointer;
}

.chatbot-suggestions button:hover {
    background: #e0e7ff;
}

@media(max-width: 600px) {
    .chatbot-wrapper {
        margin: 20px auto;
    }

    .chatbot-messages {
        height: 55vh;
        padding: 15px;
    }

    .chat-bubble {
        max-width: 90%;
    }

    .chatbot-heading h2 {
        font-size: 19px;
    }

    .chatbot-input-area {
        padding: 12px;
    }

    .chatbot-send {
        padding: 10px 16px;
    }
}
</style>

<div class="chatbot-wrapper">

    <div class="chatbot-card">

        <div class="chatbot-heading">
            <div>
                <h2>StudySync AI Assistant</h2>
                <p>Your personal study companion</p>
            </div>
            <span class="chatbot-status">Online</span>
        </div>

        <div class="chatbot-messages" id="chatMessages">

            <div class="chat-message bot">
                <div class="chat-bubble">
                    Hello! Welcome to StudySync.

                    I can help you manage assignments, check deadlines, create study plans and prepare for exams.

                    What would you like help with today?
                </div>
            </div>

            <?php foreach ($_SESSION['studysync_chat'] as $chat): ?>

                <div class="chat-message user">
                    <div class="chat-bubble"><?= htmlspecialchars($chat['user'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
                </div>

                <div class="chat-message bot">
                    <div class="chat-bubble"><?= htmlspecialchars($chat['assistant'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
                </div>

            <?php endforeach; ?>

        </div>

        <div class="chatbot-suggestions">
            <button type="button" onclick="sendSuggestion('Show my assignments')">My assignments</button>
            <button type="button" onclick="sendSuggestion('Show overdue assignments')">Overdue tasks</button>
            <button type="button" onclick="sendSuggestion('Show upcoming deadlines')">Upcoming deadlines</button>
            <button type="button" onclick="sendSuggestion('Create a study plan')">Study plan</button>
        </div>

        <form class="chatbot-input-area" id="chatForm">
            <input
                type="text"
                id="chatInput"
                name="message"
                placeholder="Ask me anything about your studies..."
                autocomplete="off"
                required
            >
            <button type="submit" class="chatbot-send" id="sendButton">
                Send
            </button>
        </form>

        <div class="chatbot-tools">
            <small>StudySync Basic Assistant</small>
            <a href="ai-chatbot.php?clear=1" class="chatbot-clear"
               onclick="return confirm('Are you sure you want to clear the chat?')">
                Clear Chat
            </a>
        </div>

    </div>
</div>

<script>
const chatForm = document.getElementById('chatForm');
const chatInput = document.getElementById('chatInput');
const chatMessages = document.getElementById('chatMessages');
const sendButton = document.getElementById('sendButton');

function scrollChat() {
    chatMessages.scrollTop = chatMessages.scrollHeight;
}

function addMessage(message, type) {
    const messageDiv = document.createElement('div');
    messageDiv.className = 'chat-message ' + type;

    const bubble = document.createElement('div');
    bubble.className = 'chat-bubble';
    bubble.textContent = message;

    messageDiv.appendChild(bubble);
    chatMessages.appendChild(messageDiv);

    scrollChat();
}

async function sendMessage(message) {

    message = message.trim();

    if (!message) return;

    addMessage(message, 'user');

    chatInput.value = '';
    sendButton.disabled = true;
    sendButton.textContent = '...';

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

        addMessage(data.reply, 'bot');

    } catch (error) {
        addMessage(
            'Sorry, something went wrong. Please refresh the page and try again.',
            'bot'
        );
        console.error(error);

    } finally {
        sendButton.disabled = false;
        sendButton.textContent = 'Send';
        chatInput.focus();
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
