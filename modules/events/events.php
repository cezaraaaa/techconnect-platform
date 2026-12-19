<?php

require_once __DIR__ . '/../../includes/module_helpers.php';

$user = require_login();

$error = '';

$types = [
    'workshop',
    'mentoring',
    'networking',
    'conference'
];

// Promote waiting participants when seats become available.
function promote_waiting($event) {

    $count = (int) one(
        "SELECT COUNT(*) AS n
         FROM event_registrations
         WHERE event_id = ? AND status = 'confirmed'",
        [$event['id']]
    )['n'];

    $waiting = rows(
        "SELECT id
         FROM event_registrations
         WHERE event_id = ? AND status = 'waiting'
         ORDER BY registration_date, id",
        [$event['id']]
    );

    foreach ($waiting as $registration) {

        if ($event['max_participants'] !== null &&
            $count >= $event['max_participants']) {

            break;
        }

        run_sql(
            "UPDATE event_registrations
             SET status = 'confirmed'
             WHERE id = ?",
            [$registration['id']]
        );

        $count++;
    }
}

// Process event operations.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $database = db();

    try {

        $action = post_string('action');

        $id = post_string('event_id') !== ''
            ? positive_id(post_string('event_id'))
            : null;

        // Start a transaction to keep registrations consistent.
        $database->beginTransaction();

        // Lock the event during concurrent registration operations.
        $event = $id
            ? one('SELECT * FROM events WHERE id = ? FOR UPDATE', [$id])
            : null;

        if ($id) {

            must($event, 'Event not found.');
        }

        // Create, update or delete an event.
        if ($action === 'save' || $action === 'delete') {

            must(
                $event
                    ? can_manage($user, $event['created_by'])
                    : can_publish($user),
                'Access denied.'
            );

            if ($action === 'delete') {

                must($event, 'Event not found.');

                run_sql(
                    'DELETE FROM events WHERE id = ?',
                    [$id]
                );

            } else {

                // Retrieve submitted event information.
                $title = trim(post_string('title'));
                $description = trim(post_string('description'));
                $date = valid_datetime(post_string('event_date'));
                $format = post_string('event_format');
                $type = post_string('event_type');
                $location = trim(post_string('location'));
                $url = trim(post_string('meeting_url'));

                $capacity = post_string('max_participants') === ''
                    ? null
                    : positive_id(post_string('max_participants'));

                // Validate event information.
                must(
                    $title !== '' &&
                    strlen($title) <= 255 &&
                    in_array($type, $types, true) &&
                    in_array($format, ['online', 'offline'], true),
                    'Invalid event details.'
                );

                // Require a meeting URL or a physical location.
                must(
                    strlen($location) <= 255 &&
                    strlen($url) <= 255 &&
                    (
                        $format === 'online'
                            ? valid_url($url)
                            : $location !== ''
                    ),
                    'Provide a valid meeting URL or location.'
                );

                $params = [
                    $title,
                    $description,
                    $date,
                    $location,
                    $type,
                    $format,
                    $url ?: null,
                    $capacity
                ];

                if ($event) {

                    // Check the number of confirmed participants.
                    $count = (int) one(
                        "SELECT COUNT(*) AS n
                         FROM event_registrations
                         WHERE event_id = ?
                         AND status = 'confirmed'",
                        [$id]
                    )['n'];

                    must(
                        $capacity === null || $capacity >= $count,
                        'Capacity is below the number of confirmed registrations.'
                    );

                    // Update the existing event.
                    run_sql(
                        'UPDATE events
                         SET title = ?,
                             description = ?,
                             event_date = ?,
                             location = ?,
                             event_type = ?,
                             event_format = ?,
                             meeting_url = ?,
                             max_participants = ?
                         WHERE id = ?',

                        array_merge($params, [$id])
                    );

                    if (strtotime($date) > time()) {

                        promote_waiting(
                            array_merge(
                                $event,
                                ['max_participants' => $capacity]
                            )
                        );
                    }

                } else {

                    // Insert a new event.
                    run_sql(
                        'INSERT INTO events
                         (
                             title,
                             description,
                             event_date,
                             location,
                             event_type,
                             event_format,
                             meeting_url,
                             max_participants,
                             created_by
                         )
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',

                        array_merge($params, [$user['id']])
                    );
                }
            }

        } elseif ($action === 'register' || $action === 'cancel') {

            // Prevent registrations after the event starts.
            must(
                $event && strtotime($event['event_date']) > time(),
                'Registration is closed.'
            );

            // Check whether the member already has a registration.
            $registration = one(
                'SELECT *
                 FROM event_registrations
                 WHERE member_id = ? AND event_id = ?',

                [$user['id'], $id]
            );

            if ($action === 'register') {

                must(
                    !$registration ||
                    $registration['status'] === 'cancelled',
                    'You are already registered.'
                );

                if ($registration) {

                    // Reactivate a cancelled registration.
                    run_sql(
                        "UPDATE event_registrations
                         SET status = 'waiting',
                             registration_date = CURRENT_TIMESTAMP
                         WHERE id = ?",

                        [$registration['id']]
                    );

                } else {

                    // Initially place the member on the waiting list.
                    run_sql(
                        "INSERT INTO event_registrations
                         (member_id, event_id, status)
                         VALUES (?, ?, 'waiting')",

                        [$user['id'], $id]
                    );
                }

            } else {

                // Cancel an existing registration.
                must(
                    $registration &&
                    $registration['status'] !== 'cancelled',
                    'No active registration.'
                );

                run_sql(
                    "UPDATE event_registrations
                     SET status = 'cancelled'
                     WHERE id = ?",

                    [$registration['id']]
                );
            }

            // Confirm waiting registrations if seats are available.
            promote_waiting($event);

        } elseif ($action === 'feedback') {

            // Feedback becomes available after the event starts.
            must(
                $event && strtotime($event['event_date']) <= time(),
                'Feedback is not open yet.'
            );

            // Only confirmed participants can submit feedback.
            $registration = one(
                "SELECT id
                 FROM event_registrations
                 WHERE member_id = ?
                 AND event_id = ?
                 AND status = 'confirmed'",

                [$user['id'], $id]
            );

            must(
                $registration,
                'Only confirmed participants may leave feedback.'
            );

            $rating = positive_id(post_string('rating'));

            must(
                $rating <= 5,
                'Rating must be between 1 and 5.'
            );

            // Insert feedback or update existing feedback.
            run_sql(
                'INSERT INTO event_feedback
                 (registration_id, rating, comment)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                 rating = VALUES(rating),
                 comment = VALUES(comment)',

                [
                    $registration['id'],
                    $rating,
                    trim(post_string('comment'))
                ]
            );

        } else {

            throw new RuntimeException('Invalid action.');
        }

        // Commit all successful database operations.
        $database->commit();

        $target_date = $date ?? ($event['event_date'] ?? null);

        redirect(
            'modules/events/events.php' .
            ($target_date
                ? '?month=' . date('Y-m', strtotime($target_date))
                : '')
        );

    } catch (RuntimeException $exception) {

        // Undo database changes if an operation fails.
        if ($database->inTransaction()) {

            $database->rollBack();
        }

        $error = $exception instanceof PDOException
            ? 'Could not save event changes.'
            : $exception->getMessage();
    }
}

// Determine the selected calendar month.
$month = get_string('month');

if (
    !preg_match('/^\d{4}-\d{2}$/D', $month) ||
    !checkdate(
        (int) substr($month, 5, 2),
        1,
        (int) substr($month, 0, 4)
    )
) {

    $month = date('Y-m');
}

$first = new DateTime($month . '-01');

$next = (clone $first)->modify('+1 month');
$previous = (clone $first)->modify('-1 month');

// Retrieve events, registration status and average ratings.
$events = rows(

    "SELECT e.*,
            r.status AS registration_status,

            (
                SELECT COUNT(*)
                FROM event_registrations
                WHERE event_id = e.id
                AND status = 'confirmed'
            ) AS confirmed,

            (
                SELECT AVG(f.rating)
                FROM event_feedback f
                JOIN event_registrations er
                    ON f.registration_id = er.id
                WHERE er.event_id = e.id
            ) AS avg_rating

     FROM events e

     LEFT JOIN event_registrations r
        ON r.event_id = e.id
        AND r.member_id = ?

     WHERE e.event_date >= ?
     AND e.event_date < ?

     ORDER BY e.event_date",

    [
        $user['id'],
        $first->format('Y-m-d'),
        $next->format('Y-m-d')
    ]
);

// Group events by calendar day.
$days = [];

foreach ($events as $event) {

    $day = (int) date('j', strtotime($event['event_date']));

    $days[$day][] = $event;
}

// Retrieve the event selected for editing.
$edit = ctype_digit(get_string('edit'))
    ? one(
        'SELECT * FROM events WHERE id = ?',
        [get_string('edit')]
    )
    : null;

if ($edit && !can_manage($user, $edit['created_by'])) {

    $edit = null;
}

include __DIR__ . '/../../includes/header.php';

?>

<h1 class="mb-4">Events</h1>

<?php if ($error): ?>

    <div class="alert alert-danger">
        <?= e($error) ?>
    </div>

<?php endif; ?>

<div class="d-flex align-items-center justify-content-between my-3">

    <a class="btn btn-outline-primary"
       href="?month=<?= e($previous->format('Y-m')) ?>">

        Previous

    </a>

    <h3 class="mb-0">

        <?= e($first->format('F Y')) ?>

    </h3>

    <a class="btn btn-outline-primary"
       href="?month=<?= e($next->format('Y-m')) ?>">

        Next

    </a>

</div>

<div class="table-responsive">

    <table class="table table-bordered bg-white">

        <thead>

            <tr>

                <?php foreach ([
                    'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'
                ] as $day): ?>

                    <th><?= $day ?></th>

                <?php endforeach; ?>

            </tr>

        </thead>

        <tbody>

            <?php

            $start = (int) $first->format('N') - 1;

            $last = (int) $first->format('t');

            $cells = (int) ceil(($start + $last) / 7) * 7;

            ?>

            <?php for ($i = 0; $i < $cells; $i++): ?>

                <?php if ($i % 7 === 0): ?>

                    <tr>

                <?php endif; ?>

                <?php $d = $i - $start + 1; ?>

                <td style="min-width:100px;height:76px">

                    <?php if ($d >= 1 && $d <= $last): ?>

                        <strong><?= $d ?></strong>

                        <?php foreach ($days[$d] ?? [] as $ev): ?>

                            <br>

                            <a href="#event-<?= e($ev['id']) ?>">

                                <?= e($ev['title']) ?>

                            </a>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </td>

                <?php if ($i % 7 === 6): ?>

                    </tr>

                <?php endif; ?>

            <?php endfor; ?>

        </tbody>

    </table>

</div>

<?php if (can_publish($user)): ?>

    <div class="card p-3 mb-4">

        <h2><?= $edit ? 'Edit Event' : 'Create Event' ?></h2>

        <form method="POST">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e(csrf_token()) ?>">

            <input type="hidden"
                   name="action"
                   value="save">

            <input type="hidden"
                   name="event_id"
                   value="<?= e($edit['id'] ?? '') ?>">

            <div class="form-group">

                <label for="title">Title</label>

                <input id="title"
                       class="form-control"
                       name="title"
                       maxlength="255"
                       value="<?= e($edit['title'] ?? '') ?>"
                       required>

            </div>

            <div class="form-group">

                <label for="description">Description</label>

                <textarea id="description"
                          class="form-control"
                          name="description"
                          rows="3"><?= e($edit['description'] ?? '') ?></textarea>

            </div>

            <div class="form-row">

                <div class="form-group col-md">

                    <label for="event_date">Date and Time</label>

                    <input id="event_date"
                           type="datetime-local"
                           class="form-control"
                           name="event_date"
                           value="<?= e(isset($edit['event_date'])
                               ? date('Y-m-d\TH:i', strtotime($edit['event_date']))
                               : '') ?>"
                           required>

                </div>

                <div class="form-group col-md">

                    <label for="event_type">Type</label>

                    <select id="event_type"
                            class="form-control"
                            name="event_type">

                        <?php foreach ($types as $t): ?>

                            <option value="<?= e($t) ?>"
                                <?= ($edit['event_type'] ?? '') === $t
                                    ? 'selected' : '' ?>>

                                <?= e(ucfirst($t)) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="form-group col-md">

                    <label for="event_format">Format</label>

                    <select id="event_format"
                            class="form-control"
                            name="event_format">

                        <?php foreach (['online', 'offline'] as $t): ?>

                            <option value="<?= e($t) ?>"
                                <?= ($edit['event_format'] ?? '') === $t
                                    ? 'selected' : '' ?>>

                                <?= e(ucfirst($t)) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

            </div>

            <div class="form-group">

                <label for="location">Location (offline)</label>

                <input id="location"
                       class="form-control"
                       name="location"
                       maxlength="255"
                       value="<?= e($edit['location'] ?? '') ?>">

            </div>

            <div class="form-group">

                <label for="meeting_url">Meeting URL (online)</label>

                <input type="url"
                       id="meeting_url"
                       class="form-control"
                       name="meeting_url"
                       maxlength="255"
                       value="<?= e($edit['meeting_url'] ?? '') ?>">

            </div>

            <div class="form-group">

                <label for="max_participants">
                    Maximum Participants (blank = unlimited)
                </label>

                <input type="number"
                       min="1"
                       id="max_participants"
                       class="form-control"
                       name="max_participants"
                       value="<?= e($edit['max_participants'] ?? '') ?>">

            </div>

            <button type="submit" class="btn btn-primary">

                Save Event

            </button>

            <?php if ($edit): ?>

                <a href="events.php" class="btn btn-outline-secondary">

                    Cancel

                </a>

            <?php endif; ?>

        </form>

    </div>

<?php endif; ?>

<div class="row">

    <?php foreach ($events as $event): ?>

        <?php $past = strtotime($event['event_date']) <= time(); ?>

        <div class="col-md-6 mb-3">

            <div class="card p-3 h-100"
                 id="event-<?= e($event['id']) ?>">

                <h3><?= e($event['title']) ?></h3>

                <p class="text-muted">

                    <?= e(date('d M Y, H:i', strtotime($event['event_date']))) ?>

                    |

                    <?= e($event['event_type']) ?>

                    |

                    <?= e($event['event_format']) ?>

                </p>

                <p>

                    <?= nl2br(e($event['description'])) ?>

                </p>

                <p>

                    <?= e($event['location']) ?>

                    |

                    <?= e($event['confirmed']) ?>

                    /

                    <?= e($event['max_participants'] ?? 'Unlimited') ?>

                    participants

                </p>

                <?php if ($event['avg_rating'] !== null): ?>

                    <p>

                        Rating:

                        <?= e(number_format($event['avg_rating'], 1)) ?>/5

                    </p>

                <?php endif; ?>

                <?php if ($event['registration_status']): ?>

                    <p>

                        Status:

                        <strong>

                            <?= e($event['registration_status']) ?>

                        </strong>

                    </p>

                <?php endif; ?>

                <?php if (
                    $event['registration_status'] === 'confirmed' &&
                    $event['event_format'] === 'online' &&
                    valid_url($event['meeting_url'])
                ): ?>

                    <a href="<?= e($event['meeting_url']) ?>"
                       target="_blank"
                       rel="noopener noreferrer"
                       class="mb-2">

                        Join Online

                    </a>

                <?php endif; ?>

                <?php if (!$past): ?>

                    <form method="POST" class="mb-2">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= e(csrf_token()) ?>">

                        <input type="hidden"
                               name="event_id"
                               value="<?= e($event['id']) ?>">

                        <?php

                        $registered = in_array(
                            $event['registration_status'],
                            ['confirmed', 'waiting'],
                            true
                        );

                        ?>

                        <button class="btn btn-primary"
                                name="action"
                                value="<?= $registered ? 'cancel' : 'register' ?>">

                            <?= $registered
                                ? 'Cancel Registration'
                                : 'Register' ?>

                        </button>

                    </form>

                <?php elseif ($event['registration_status'] === 'confirmed'): ?>

                    <form method="POST" class="mb-2">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= e(csrf_token()) ?>">

                        <input type="hidden"
                               name="event_id"
                               value="<?= e($event['id']) ?>">

                        <input type="hidden"
                               name="action"
                               value="feedback">

                        <label>

                            Rating

                            <select class="form-control" name="rating">

                                <?php for ($r = 1; $r <= 5; $r++): ?>

                                    <option value="<?= $r ?>">

                                        <?= $r ?>

                                    </option>

                                <?php endfor; ?>

                            </select>

                        </label>

                        <textarea class="form-control mb-2"
                                  aria-label="Feedback"
                                  name="comment"
                                  placeholder="Feedback"></textarea>

                        <button type="submit" class="btn btn-primary">

                            Save Feedback

                        </button>

                    </form>

                <?php endif; ?>

                <?php if (can_manage($user, $event['created_by'])): ?>

                    <div class="mt-auto">

                        <a class="btn btn-outline-secondary btn-sm"
                           href="?month=<?= e($month) ?>&amp;edit=<?= e($event['id']) ?>">

                            Edit

                        </a>

                        <form method="POST"
                              class="d-inline"
                              onsubmit="return confirm('Delete this event?')">

                            <input type="hidden"
                                   name="csrf_token"
                                   value="<?= e(csrf_token()) ?>">

                            <input type="hidden"
                                   name="event_id"
                                   value="<?= e($event['id']) ?>">

                            <button class="btn btn-outline-danger btn-sm"
                                    name="action"
                                    value="delete">

                                Delete

                            </button>

                        </form>

                    </div>

                <?php endif; ?>

            </div>

        </div>

    <?php endforeach; ?>

</div>

<?php if (!$events): ?>

    <p>No events in this month.</p>

<?php endif; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>