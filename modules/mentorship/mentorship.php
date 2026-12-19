<?php

require_once __DIR__ . '/../../includes/module_helpers.php';

$user = require_login();

$error = '';

// Process mentorship operations.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    try {

        $action = post_string('action');

        // Request a mentorship.
        if ($action === 'request') {

            $mentor_id = positive_id(post_string('mentor_id'));

            // Verify that the selected member is an active mentor.
            $mentor = one(
                "SELECT id
                 FROM members
                 WHERE id = ?
                 AND role = 'mentor'
                 AND status = 'active'",

                [$mentor_id]
            );

            must(
                $mentor && $mentor_id != $user['id'],
                'Select a valid mentor.'
            );

            // Check whether a mentorship already exists.
            $existing = one(
                'SELECT id, status
                 FROM mentorships
                 WHERE mentor_id = ? AND mentee_id = ?',

                [$mentor_id, $user['id']]
            );

            must(
                !$existing ||
                in_array($existing['status'], ['rejected', 'completed'], true),
                'A request already exists.'
            );

            $goals = trim(post_string('goals'));

            must($goals !== '', 'Describe your goals.');

            if ($existing) {

                // Reopen a rejected or completed mentorship.
                run_sql(
                    "UPDATE mentorships
                     SET status = 'pending',
                         goals = ?,
                         progress = 0,
                         start_date = NULL
                     WHERE id = ?
                     AND status IN ('rejected', 'completed')",

                    [$goals, $existing['id']]
                );

            } else {

                // Create a new mentorship request.
                run_sql(
                    'INSERT INTO mentorships
                     (mentor_id, mentee_id, goals)
                     VALUES (?, ?, ?)',

                    [$mentor_id, $user['id'], $goals]
                );
            }

        } elseif (in_array(
            $action,
            ['accept', 'reject', 'progress', 'schedule', 'complete_program'],
            true
        )) {

            $id = positive_id(post_string('mentorship_id'));

            $m = one(
                'SELECT * FROM mentorships WHERE id = ?',
                [$id]
            );

            // Only the assigned mentor can manage the mentorship.
            must(
                $m &&
                $m['mentor_id'] == $user['id'] &&
                $user['role'] === 'mentor',

                'Only the assigned mentor can perform this action.'
            );

            // Accept or reject a pending request.
            if ($action === 'accept' || $action === 'reject') {

                must(
                    $m['status'] === 'pending',
                    'Request is not pending.'
                );

                if ($action === 'accept') {

                    run_sql(
                        "UPDATE mentorships
                         SET status = 'active',
                             start_date = CURRENT_DATE
                         WHERE id = ?
                         AND status = 'pending'",

                        [$id]
                    );

                } else {

                    run_sql(
                        "UPDATE mentorships
                         SET status = 'rejected'
                         WHERE id = ?
                         AND status = 'pending'",

                        [$id]
                    );
                }

            } else {

                must(
                    $m['status'] === 'active',
                    'Mentorship is not active.'
                );

                // Update mentorship progress.
                if ($action === 'progress') {

                    $progress = filter_var(
                        post_string('progress'),
                        FILTER_VALIDATE_INT,
                        [
                            'options' => [
                                'min_range' => 0,
                                'max_range' => 100
                            ]
                        ]
                    );

                    must(
                        $progress !== false,
                        'Progress must be 0 to 100.'
                    );

                    run_sql(
                        'UPDATE mentorships
                         SET progress = ?
                         WHERE id = ?',

                        [$progress, $id]
                    );

                } elseif ($action === 'complete_program') {

                    // Check whether scheduled sessions still exist.
                    $pending = one(
                        "SELECT COUNT(*) AS n
                         FROM mentorship_sessions
                         WHERE mentorship_id = ?
                         AND status = 'scheduled'",

                        [$id]
                    );

                    must(
                        (int) $pending['n'] === 0,
                        'Complete or cancel all scheduled sessions first.'
                    );

                    // Complete the mentorship program.
                    run_sql(
                        "UPDATE mentorships
                         SET progress = 100,
                             status = 'completed'
                         WHERE id = ?",

                        [$id]
                    );

                } else {

                    // Retrieve session information.
                    $date = valid_datetime(post_string('session_date'));
                    $topic = trim(post_string('topic'));
                    $url = trim(post_string('meeting_url'));

                    // Validate the session details.
                    must(
                        strtotime($date) > time() &&
                        $topic !== '' &&
                        strlen($topic) <= 255 &&
                        (
                            $url === '' ||
                            (strlen($url) <= 255 && valid_url($url))
                        ),

                        'Enter a future date, topic and valid optional link.'
                    );

                    // Schedule a new mentorship session.
                    run_sql(
                        'INSERT INTO mentorship_sessions
                         (
                             mentorship_id,
                             session_date,
                             topic,
                             meeting_url,
                             notes
                         )
                         VALUES (?, ?, ?, ?, ?)',

                        [
                            $id,
                            $date,
                            $topic,
                            $url ?: null,
                            trim(post_string('notes'))
                        ]
                    );
                }
            }

        } elseif ($action === 'session_status' || $action === 'feedback') {

            $id = positive_id(post_string('session_id'));

            // Retrieve session and mentorship information.
            $session = one(
                'SELECT s.*,
                        m.mentor_id,
                        m.mentee_id,
                        m.status AS mentorship_status

                 FROM mentorship_sessions s

                 JOIN mentorships m
                    ON s.mentorship_id = m.id

                 WHERE s.id = ?',

                [$id]
            );

            must($session, 'Session not found.');

            if ($action === 'session_status') {

                // Verify session management permissions.
                must(
                    $session['mentor_id'] == $user['id'] &&
                    $user['role'] === 'mentor' &&
                    $session['mentorship_status'] === 'active' &&
                    $session['status'] === 'scheduled',

                    'Access denied.'
                );

                $status = post_string('status');

                must(
                    in_array($status, ['completed', 'cancelled'], true),
                    'Invalid status.'
                );

                must(
                    $status === 'cancelled' ||
                    strtotime($session['session_date']) <= time(),

                    'The session has not started yet.'
                );

                // Complete or cancel the session.
                run_sql(
                    'UPDATE mentorship_sessions
                     SET status = ?, notes = ?
                     WHERE id = ?',

                    [
                        $status,
                        trim(post_string('notes')),
                        $id
                    ]
                );

            } else {

                // Only the mentee can rate a completed session.
                must(
                    $session['mentee_id'] == $user['id'] &&
                    $session['status'] === 'completed',

                    'Only the mentee can rate a completed session.'
                );

                $rating = positive_id(post_string('rating'));

                must(
                    $rating <= 5,
                    'Rating must be 1 to 5.'
                );

                // Insert or update session feedback.
                run_sql(
                    'INSERT INTO mentorship_feedback
                     (session_id, rating, comment)
                     VALUES (?, ?, ?)

                     ON DUPLICATE KEY UPDATE
                     rating = VALUES(rating),
                     comment = VALUES(comment)',

                    [
                        $id,
                        $rating,
                        trim(post_string('comment'))
                    ]
                );
            }

        } else {

            throw new RuntimeException('Invalid action.');
        }

        redirect('modules/mentorship/mentorship.php');

    } catch (RuntimeException $exception) {

        $error = $exception instanceof PDOException
            ? 'Could not save mentorship changes.'
            : $exception->getMessage();
    }
}

// Convert expertise into individual skills.
function mentorship_skills($text) {

    return array_filter(
        array_map(
            'trim',
            explode(',', mb_strtolower((string) $text))
        )
    );
}

// Retrieve all available mentors.
$mentors = rows(
    "SELECT id,
            first_name,
            last_name,
            profession,
            company,
            expertise,
            experience_years

     FROM members

     WHERE role = 'mentor'
     AND status = 'active'
     AND id <> ?",

    [$user['id']]
);

// Calculate a compatibility score for each mentor.
foreach ($mentors as &$mentor) {

    $shared = array_unique(
        array_intersect(
            mentorship_skills($user['expertise']),
            mentorship_skills($mentor['expertise'])
        )
    );

    $mentor['score'] = count($shared);

    // Add points for the same profession.
    if (
        !empty($user['profession']) &&
        strcasecmp(
            $user['profession'],
            (string) $mentor['profession']
        ) === 0
    ) {

        $mentor['score'] += 3;
    }
}

unset($mentor);

// Sort mentors according to their compatibility scores.
usort($mentors, function ($a, $b) {

    return $b['score'] <=> $a['score'];
});

// Retrieve mentorships associated with the current user.
$programs = rows(

    "SELECT m.*,
            CONCAT(a.first_name, ' ', a.last_name) AS mentor_name,
            CONCAT(b.first_name, ' ', b.last_name) AS mentee_name

     FROM mentorships m

     JOIN members a ON m.mentor_id = a.id

     JOIN members b ON m.mentee_id = b.id

     WHERE m.mentor_id = ?
     OR m.mentee_id = ?

     ORDER BY m.created_at DESC",

    [$user['id'], $user['id']]
);

include __DIR__ . '/../../includes/header.php';

?>

<h1 class="mb-4">Mentorship Program</h1>

<?php if ($error): ?>

    <div class="alert alert-danger">

        <?= e($error) ?>

    </div>

<?php endif; ?>

<h2 class="mt-4">Find a Mentor</h2>

<div class="row">

    <?php foreach ($mentors as $mentor): ?>

        <div class="col-md-4 mb-3">

            <div class="card p-3 h-100">

                <h4>

                    <?= e($mentor['first_name'] . ' ' . $mentor['last_name']) ?>

                </h4>

                <p>

                    <?= e($mentor['profession']) ?>

                    <br>

                    <?= e($mentor['company']) ?>

                    <br>

                    <?= e($mentor['expertise']) ?>

                </p>

                <p>

                    <?= $mentor['experience_years'] === null
                        ? 'Experience not specified'
                        : e($mentor['experience_years']) . ' years of experience' ?>

                </p>

                <?php if ($mentor['score'] > 0): ?>

                    <p>

                        Match score: <?= e($mentor['score']) ?>

                    </p>

                <?php endif; ?>

                <a class="mb-2"
                   href="../users/profile.php?id=<?= e($mentor['id']) ?>">

                    View Profile

                </a>

                <form method="POST" class="mt-auto">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e(csrf_token()) ?>">

                    <input type="hidden"
                           name="mentor_id"
                           value="<?= e($mentor['id']) ?>">

                    <textarea class="form-control mb-2"
                              name="goals"
                              aria-label="Mentorship goals"
                              placeholder="Your mentorship goals"
                              required></textarea>

                    <button class="btn btn-primary"
                            name="action"
                            value="request">

                        Request Mentorship

                    </button>

                </form>

            </div>

        </div>

    <?php endforeach; ?>

</div>

<?php if (!$mentors): ?>

    <p>No mentors are available yet.</p>

<?php endif; ?>

<h2 class="mt-4">My Mentorships</h2>

<?php foreach ($programs as $m): ?>

    <?php

    $is_mentor = $m['mentor_id'] == $user['id'] &&
                 $user['role'] === 'mentor';

    ?>

    <div class="card p-3 mb-3">

        <h3>

            <?= e($m['mentor_name']) ?>

            &amp;

            <?= e($m['mentee_name']) ?>

        </h3>

        <p>

            Status: <?= e($m['status']) ?>

            |

            Goals: <?= e($m['goals']) ?>

        </p>

        <div class="progress mb-3">

            <div class="progress-bar bg-primary"
                 role="progressbar"
                 style="width:<?= (int) $m['progress'] ?>%"
                 aria-valuenow="<?= (int) $m['progress'] ?>"
                 aria-valuemin="0"
                 aria-valuemax="100">

                <?= (int) $m['progress'] ?>%

            </div>

        </div>

        <?php if ($is_mentor && $m['status'] === 'pending'): ?>

            <form method="POST" class="mb-3">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e(csrf_token()) ?>">

                <input type="hidden"
                       name="mentorship_id"
                       value="<?= e($m['id']) ?>">

                <button class="btn btn-primary"
                        name="action"
                        value="accept">

                    Accept

                </button>

                <button class="btn btn-outline-danger"
                        name="action"
                        value="reject">

                    Reject

                </button>

            </form>

        <?php elseif ($is_mentor && $m['status'] === 'active'): ?>

            <form method="POST" class="form-inline mb-3">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e(csrf_token()) ?>">

                <input type="hidden"
                       name="mentorship_id"
                       value="<?= e($m['id']) ?>">

                <label>

                    Progress

                    <input type="number"
                           class="form-control mx-2"
                           min="0"
                           max="100"
                           name="progress"
                           value="<?= e($m['progress']) ?>"
                           required>

                </label>

                <button class="btn btn-primary mr-2"
                        name="action"
                        value="progress">

                    Update

                </button>

                <button class="btn btn-outline-secondary"
                        name="action"
                        value="complete_program">

                    Complete Program

                </button>

            </form>

            <h4>Schedule Session</h4>

            <form method="POST" class="mb-3">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e(csrf_token()) ?>">

                <input type="hidden"
                       name="mentorship_id"
                       value="<?= e($m['id']) ?>">

                <div class="form-group">

                    <label>

                        Date and Time

                        <input type="datetime-local"
                               class="form-control"
                               name="session_date"
                               required>

                    </label>

                </div>

                <input class="form-control mb-2"
                       name="topic"
                       aria-label="Topic"
                       placeholder="Topic"
                       maxlength="255"
                       required>

                <input type="url"
                       class="form-control mb-2"
                       name="meeting_url"
                       aria-label="Meeting link"
                       placeholder="Meeting URL (optional)">

                <textarea class="form-control mb-2"
                          aria-label="Notes"
                          name="notes"
                          placeholder="Notes"></textarea>

                <button class="btn btn-primary"
                        name="action"
                        value="schedule">

                    Schedule

                </button>

            </form>

        <?php endif; ?>

        <h4>Sessions</h4>

        <?php

        // Retrieve sessions and their feedback.
        $sessions = rows(

            'SELECT s.*, f.rating, f.comment

             FROM mentorship_sessions s

             LEFT JOIN mentorship_feedback f
                ON s.id = f.session_id

             WHERE s.mentorship_id = ?

             ORDER BY s.session_date',

            [$m['id']]
        );

        ?>

        <?php foreach ($sessions as $s): ?>

            <div class="border rounded p-3 mb-2">

                <strong><?= e($s['topic']) ?></strong>

                |

                <?= e($s['session_date']) ?>

                |

                <?= e($s['status']) ?>

                <p><?= e($s['notes']) ?></p>

                <?php if (
                    $s['meeting_url'] &&
                    valid_url($s['meeting_url'])
                ): ?>

                    <a href="<?= e($s['meeting_url']) ?>"
                       target="_blank"
                       rel="noopener noreferrer">

                        Join Session

                    </a>

                <?php endif; ?>

                <?php if (
                    $is_mentor &&
                    $m['status'] === 'active' &&
                    $s['status'] === 'scheduled'
                ): ?>

                    <form method="POST">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= e(csrf_token()) ?>">

                        <input type="hidden"
                               name="session_id"
                               value="<?= e($s['id']) ?>">

                        <input type="hidden"
                               name="action"
                               value="session_status">

                        <textarea class="form-control my-2"
                                  name="notes"
                                  aria-label="Session notes"><?= e($s['notes']) ?></textarea>

                        <button class="btn btn-sm btn-primary"
                                name="status"
                                value="completed">

                            Mark Completed

                        </button>

                        <button class="btn btn-sm btn-outline-secondary"
                                name="status"
                                value="cancelled">

                            Cancel Session

                        </button>

                    </form>

                <?php endif; ?>

                <?php if ($s['rating'] !== null): ?>

                    <p>

                        Feedback:

                        <?= e($s['rating']) ?>/5

                        |

                        <?= e($s['comment']) ?>

                    </p>

                <?php endif; ?>

                <?php if (
                    $m['mentee_id'] == $user['id'] &&
                    $s['status'] === 'completed'
                ): ?>

                    <form method="POST">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= e(csrf_token()) ?>">

                        <input type="hidden"
                               name="session_id"
                               value="<?= e($s['id']) ?>">

                        <label>

                            Rating

                            <select class="form-control" name="rating">

                                <?php for ($r = 1; $r <= 5; $r++): ?>

                                    <option value="<?= $r ?>"
                                        <?= $s['rating'] == $r
                                            ? 'selected' : '' ?>>

                                        <?= $r ?>

                                    </option>

                                <?php endfor; ?>

                            </select>

                        </label>

                        <textarea class="form-control mb-2"
                                  name="comment"
                                  aria-label="Feedback"
                                  placeholder="Feedback"><?= e($s['comment']) ?></textarea>

                        <button class="btn btn-primary btn-sm"
                                name="action"
                                value="feedback">

                            Save Feedback

                        </button>

                    </form>

                <?php endif; ?>

            </div>

        <?php endforeach; ?>

        <?php if (!$sessions): ?>

            <p>No sessions yet.</p>

        <?php endif; ?>

    </div>

<?php endforeach; ?>

<?php if (!$programs): ?>

    <p>You have no mentorships yet.</p>

<?php endif; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>