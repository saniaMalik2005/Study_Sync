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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['message'])) {

    header('Content-Type: application/json; charset=utf-8');

    $message = trim((string) $_POST['message']);

    if ($message === '') {
        echo json_encode(['reply' => 'Please enter a question.']);
        exit;
    }

    $text = strtolower($message);
    $reply = '';

    // Load logged-in user's assignments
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
    if (
        preg_match('/overdue|late|à¦¬à¦•à§‡à§Ÿà¦¾|à¦¬à¦•à§‡à¦¯à¦¼à¦¾|à¦¡à§‡à¦¡à¦²à¦¾à¦‡à¦¨ à¦ªà¦¾à¦°|à¦¦à§‡à¦°à¦¿/u', $text)
    ) {

        if ($assignmentLoadFailed) {

            $reply = "Sorry, I couldn't load your assignments right now.";

        } else {

            $items = array_filter($allAssignments, function ($a) use ($today) {

                return ($a['status'] ?? '') !== 'completed'
                    && !empty($a['due_date'])
                    && $a['due_date'] < $today;

            });

            if (empty($items)) {

                $reply = "ðŸŽ‰ Great! You have no overdue assignments.";

            } else {

                $reply = "âš ï¸ Your overdue assignments:\n\n";

                foreach ($items as $a) {

                    $reply .= "â€¢ " . ($a['title'] ?? 'Untitled') . "\n";
                    $reply .= "Subject: " . ($a['subject_name'] ?? 'No subject') . "\n";
                    $reply .= "Due: " . ($a['due_date'] ?? 'Unknown') . "\n\n";

                }
            }
        }

    }

    // UPCOMING DEADLINES
    elseif (
        preg_match('/upcoming|next 7 days|à¦†à¦—à¦¾à¦®à§€ à§­ à¦¦à¦¿à¦¨|à¦¸à¦¾à¦®à¦¨à§‡à¦° à¦¡à§‡à¦¡à¦²à¦¾à¦‡à¦¨/u', $text)
    ) {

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

                $reply = "ðŸ“… You have no upcoming deadlines in the next 7 days.";

            } else {

                $reply = "ðŸ“… Your upcoming deadlines:\n\n";

                foreach ($items as $a) {

                    $reply .= "â€¢ " . ($a['title'] ?? 'Untitled') . "\n";
                    $reply .= "Subject: " . ($a['subject_name'] ?? 'No subject') . "\n";
                    $reply .= "Due: " . ($a['due_date'] ?? 'Unknown') . "\n\n";

                }
            }
        }

    // HIGH PRIORITY
    } elseif (
        preg_match('/high priority|priority high|à¦‰à¦šà§à¦š à¦…à¦—à§à¦°à¦¾à¦§à¦¿à¦•à¦¾à¦°/u', $text)
    ) {

        if ($assignmentLoadFailed) {

            $reply = "Sorry, I couldn't load your assignments right now.";

        } else {

            $items = array_filter($allAssignments, function ($a) {

                return ($a['priority'] ?? '') === 'high'
                    && ($a['status'] ?? '') !== 'completed';

            });

            if (empty($items)) {

                $reply = "âœ… You have no incomplete high-priority assignments.";

            } else {

                $reply = "ðŸ”¥ Your high-priority assignments:\n\n";

                foreach ($items as $a) {

                    $reply .= "â€¢ " . ($a['title'] ?? 'Untitled') . "\n";
                    $reply .= "Due: " . ($a['due_date'] ?? 'Unknown') . "\n\n";

                }
            }
        }

    // PENDING COUNT
    } elseif (
        preg_match('/how many.*pending|pending.*how many|count.*pending|à¦•à¦¤.*pending/u', $text)
    ) {

        if ($assignmentLoadFailed) {

            $reply = "Sorry, I couldn't load your assignments right now.";

        } else {

            $items = array_filter($allAssignments, function ($a) {

                return ($a['status'] ?? '') === 'pending';

            });

            $reply = "ðŸ“š You have " . count($items) . " pending assignment(s).";

        }

    // SHOW ASSIGNMENTS
    } elseif (
        preg_match('/my assignments|show assignments|list assignments|à¦†à¦®à¦¾à¦° à¦…à§à¦¯à¦¾à¦¸à¦¾à¦‡à¦¨à¦®à§‡à¦¨à§à¦Ÿ|à¦¸à¦¬ à¦…à§à¦¯à¦¾à¦¸à¦¾à¦‡à¦¨à¦®à§‡à¦¨à§à¦Ÿ/u', $text)
    ) {

        if ($assignmentLoadFailed) {

            $reply = "Sorry, I couldn't load your assignments right now.";

        } elseif (empty($allAssignments)) {

            $reply = "ðŸ“š You haven't added any assignments yet.";

        } else {

            $reply = "ðŸ“š Your assignments:\n\n";

            foreach (array_slice($allAssignments, 0, 15) as $a) {

                $reply .= "â€¢ " . ($a['title'] ?? 'Untitled') . "\n";
                $reply .= "Subject: " . ($a['subject_name'] ?? 'No subject') . "\n";
                $reply .= "Priority: " . ($a['priority'] ?? 'unknown') . "\n";
                $reply .= "Status: " . ($a['status'] ?? 'unknown') . "\n";
                $reply .= "Due: " . ($a['due_date'] ?? 'Unknown') . "\n\n";

            }
        }

    // GREETING
    } elseif (
        preg_match('/hello|hi|hey|à¦¹à§à¦¯à¦¾à¦²à§‹|à¦¹à¦¾à¦‡/u', $text)
    ) {

        $reply = "Hey there! ðŸ‘‹ Welcome to StudySync. What would you like to study today?";

    // ASSIGNMENT HELP
    } elseif (
        preg_match('/assignment|à¦…à§à¦¯à¦¾à¦¸à¦¾à¦‡à¦¨à¦®à§‡à¦¨à§à¦Ÿ/u', $text)
    ) {

        $reply = "ðŸ“š Let's tackle your assignment!\n\n"
            . "1. Understand the requirements.\n"
            . "2. Break the task into smaller steps.\n"
            . "3. Start with the most important part.\n"
            . "4. Review your work before submission.\n\n"
            . "You've got this! ðŸ’ª";

    // STUDY PLAN
    } elseif (
        preg_match('/plan|routine|schedule|à¦°à§à¦Ÿà¦¿à¦¨|à¦ªà§œà¦¾à¦° à¦ªà¦°à¦¿à¦•à¦²à§à¦ªà¦¨à¦¾|à¦ªà¦¡à¦¼à¦¾à¦° à¦ªà¦°à¦¿à¦•à¦²à§à¦ªà¦¨à¦¾/u', $text)
    ) {

        $reply = "âœ¨ Here's a simple study plan:\n\n"
            . "09:00 â€“ 09:25 Focused study\n"
            . "09:25 â€“ 09:30 Short break\n"
            . "09:30 â€“ 09:55 Practice questions\n"
            . "09:55 â€“ 10:05 Rest\n"
            . "10:05 â€“ 10:30 Revision\n\n"
            . "Adjust the times to fit your day!";

    // EXAM HELP
    } elseif (
        preg_match('/exam|à¦ªà¦°à§€à¦•à§à¦·à¦¾/u', $text)
    ) {

        $reply = "ðŸŽ¯ Exam preparation tips:\n\n"
            . "â€¢ Make a topic checklist.\n"
            . "â€¢ Study difficult topics first.\n"
            . "â€¢ Practice past questions.\n"
            . "â€¢ Revise using short notes.\n"
            . "â€¢ Get enough rest before the exam.";

    // DEADLINES
    } elseif (
        preg_match('/deadline|à¦¡à§‡à¦¡à¦²à¦¾à¦‡à¦¨/u', $text)
    ) {

        if ($assignmentLoadFailed) {

            $reply = "â° I couldn't load your deadline data right now.";

        } else {

            $upcoming = array_filter($allAssignments, function ($a) use ($today) {

                return ($a['status'] ?? '') !== 'completed'
                    && !empty($a['due_date'])
                    && $a['due_date'] >= $today;

            });

            if (empty($upcoming)) {

                $reply = "ðŸŽ‰ You have no pending future deadlines.";

            } else {

                usort($upcoming, function ($a, $b) {

                    return strcmp(
                        $a['due_date'] ?? '',
                        $b['due_date'] ?? ''
                    );

                });

                $reply = "â° Your next deadlines:\n\n";

                foreach (array_slice($upcoming, 0, 10) as $a) {

                    $reply .= "â€¢ " . ($a['title'] ?? 'Untitled');
                    $reply .= " â€” " . ($a['due_date'] ?? 'Unknown') . "\n";

                }
            }
        }

    // NOTES
    } elseif (
        preg_match('/note|à¦¨à§‹à¦Ÿ/u', $text)
    ) {

        $reply = "ðŸ“ Great notes should be simple and organized!\n\n"
            . "â€¢ Use clear headings.\n"
            . "â€¢ Highlight key concepts.\n"
            . "â€¢ Write short explanations.\n"
            . "â€¢ Add examples where necessary.\n"
            . "â€¢ Review your notes regularly.";

    // MOTIVATION
    } elseif (
        preg_match('/motivat|tired|à¦®à¦¨ à¦¬à¦¸à§‡ à¦¨à¦¾|à¦•à§à¦²à¦¾à¦¨à§à¦¤/u', $text)
    ) {

        $reply = "ðŸŒ± Remember, progress is more important than perfection.\n\n"
            . "Start with just 10 minutes. One small step is still progress. You've got this! ðŸ’œ";

    // DEFAULT RESPONSE
    } else {

        $reply = "Thanks for asking! ðŸ’œ\n\n"
            . "I'm currently in StudySync Basic Assistant mode.\n\n"
            . "I can help you with:\n"
            . "â€¢ Your assignments\n"
            . "â€¢ Pending tasks\n"
            . "â€¢ Overdue assignments\n"
            . "â€¢ Upcoming deadlines\n"
            . "â€¢ High-priority assignments\n"
            . "â€¢ Study plans\n"
            . "â€¢ Exam preparation\n\n"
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
?>

