<?php

require_once __DIR__ . '/../../includes/module_helpers.php';

$user = require_login();
$error = '';

$job_types = ['full-time', 'part-time', 'internship'];
$work_types = ['remote', 'hybrid', 'on-site'];
$statuses = ['pending', 'reviewed', 'accepted', 'rejected'];

// Process form submissions.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    try {

        $action = post_string('action');
        $id = (int) post_string('job_id');
        $job = one('SELECT * FROM jobs WHERE id = ?', [$id]);

        // Create or update a job.
        if ($action === 'save') {

            must(
                $id ? ($job && can_manage($user, $job['posted_by']))
                    : can_publish($user),
                'Access denied.'
            );

            $data = [
                trim(post_string('title')),
                trim(post_string('description')),
                trim(post_string('company')),
                trim(post_string('location')),
                post_string('job_type'),
                post_string('work_type'),
                trim(post_string('requirements')),
                post_string('deadline') ?: null
            ];

            must(
                $data[0] !== '' &&
                $data[2] !== '' &&
                $data[6] !== '' &&
                strlen($data[0]) <= 255 &&
                strlen($data[2]) <= 100 &&
                strlen($data[3]) <= 255 &&
                in_array($data[4], $job_types, true) &&
                in_array($data[5], $work_types, true),
                'Invalid job information.'
            );

            if ($data[7] !== null) {
                valid_date($data[7]);
            }

            if ($id) {

                run_sql(
                    'UPDATE jobs SET title=?, description=?, company=?,
                     location=?, job_type=?, work_type=?, requirements=?,
                     deadline=? WHERE id=?',

                    array_merge($data, [$id])
                );

            } else {

                run_sql(
                    'INSERT INTO jobs
                     (title, description, company, location, job_type,
                      work_type, requirements, deadline, posted_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',

                    array_merge($data, [$user['id']])
                );
            }

        // Delete a job.
        } elseif ($action === 'delete') {

            must(
                $job && can_manage($user, $job['posted_by']),
                'Access denied.'
            );

            run_sql('DELETE FROM jobs WHERE id = ?', [$id]);

        // Apply for a job.
        } elseif ($action === 'apply') {

            must(
                $job && (!$job['deadline'] || $job['deadline'] >= date('Y-m-d')),
                'Applications are closed.'
            );

            must(
                !one(
                    'SELECT id FROM job_applications
                     WHERE job_id = ? AND member_id = ?',
                    [$id, $user['id']]
                ),
                'You already applied.'
            );

            run_sql(
                'INSERT INTO job_applications
                 (job_id, member_id, cover_letter)
                 VALUES (?, ?, ?)',

                [$id, $user['id'], trim(post_string('cover_letter'))]
            );

        // Update an application status.
        } elseif ($action === 'review') {

            $application_id = positive_id(post_string('application_id'));

            $application = one(
                'SELECT a.*, j.posted_by
                 FROM job_applications a
                 JOIN jobs j ON a.job_id = j.id
                 WHERE a.id = ?',

                [$application_id]
            );

            $status = post_string('status');

            must(
                $application &&
                can_manage($user, $application['posted_by']) &&
                in_array($status, $statuses, true),
                'Invalid operation.'
            );

            run_sql(
                'UPDATE job_applications SET status = ? WHERE id = ?',
                [$status, $application_id]
            );

        } else {

            throw new RuntimeException('Invalid action.');
        }

        redirect('modules/jobs/jobs.php');

    } catch (RuntimeException $exception) {

        $error = $exception instanceof PDOException
            ? 'Database operation failed.'
            : $exception->getMessage();
    }
}

// Search and filter jobs.
$search = get_string('search');

$sql = 'SELECT * FROM jobs WHERE
        (title LIKE ? OR description LIKE ? OR requirements LIKE ?)';

$params = array_fill(0, 3, '%' . $search . '%');

foreach (['company', 'location', 'job_type', 'work_type'] as $field) {

    if (get_string($field) !== '') {

        $sql .= ' AND ' . $field . ' LIKE ?';
        $params[] = '%' . get_string($field) . '%';
    }
}

$jobs = rows($sql . ' ORDER BY created_at DESC', $params);

// Retrieve the selected job for editing.
$edit = one(
    'SELECT * FROM jobs WHERE id = ?',
    [(int) get_string('edit')]
);

if ($edit && !can_manage($user, $edit['posted_by'])) {

    $edit = null;
}

// Recommend jobs based on professional skills.
$skills = array_unique(array_filter(array_map(
    'trim',
    explode(',', strtolower((string) $user['expertise']))
)));

foreach ($jobs as &$job) {

    $job['score'] = 0;

    $text = strtolower(
        $job['title'] . ' ' .
        $job['requirements'] . ' ' .
        $job['description']
    );

    foreach ($skills as $skill) {

        if (strpos($text, $skill) !== false) {
            $job['score']++;
        }
    }

    if (!$job['deadline'] || $job['deadline'] >= date('Y-m-d')) {
        // Keep the calculated score for open jobs.
    } else {
        $job['score'] = 0;
    }
}

unset($job);

// Display matching jobs first.
usort($jobs, function ($a, $b) {
    return $b['score'] <=> $a['score'];
});

include __DIR__ . '/../../includes/header.php';

?>

<h1 class="mb-4">Jobs Board</h1>

<?php if ($error): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<form method="GET" class="card p-3 mb-4">

    <div class="form-row">

        <?php foreach (['search', 'company', 'location'] as $field): ?>

            <div class="form-group col-md">
                <label><?= ucfirst($field) ?></label>
                <input class="form-control"
                       name="<?= $field ?>"
                       value="<?= e(get_string($field)) ?>">
            </div>

        <?php endforeach; ?>

        <?php foreach ([
            'job_type' => $job_types,
            'work_type' => $work_types
        ] as $field => $options): ?>

            <div class="form-group col-md">

                <label><?= ucfirst(str_replace('_', ' ', $field)) ?></label>

                <select class="form-control" name="<?= $field ?>">

                    <option value="">All</option>

                    <?php foreach ($options as $option): ?>

                        <option value="<?= e($option) ?>"
                            <?= get_string($field) === $option ? 'selected' : '' ?>>

                            <?= e($option) ?>

                        </option>

                    <?php endforeach; ?>

                </select>
            </div>

        <?php endforeach; ?>

    </div>

    <button class="btn btn-primary">Search Jobs</button>

</form>

<?php if (can_publish($user)): ?>

    <div class="card p-3 mb-4">

        <h2><?= $edit ? 'Edit Job' : 'Publish a Job' ?></h2>

        <form method="POST">

            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="job_id" value="<?= e($edit['id'] ?? '') ?>">

            <?php foreach (['title', 'company', 'location'] as $field): ?>

                <label><?= ucfirst($field) ?></label>

                <input class="form-control mb-2"
                       name="<?= $field ?>"
                       value="<?= e($edit[$field] ?? '') ?>"
                       <?= $field !== 'location' ? 'required' : '' ?>>

            <?php endforeach; ?>

            <label>Description</label>

            <textarea class="form-control mb-2"
                      name="description"><?= e($edit['description'] ?? '') ?></textarea>

            <label>Requirements</label>

            <textarea class="form-control mb-2"
                      name="requirements"
                      required><?= e($edit['requirements'] ?? '') ?></textarea>

            <?php foreach ([
                'job_type' => $job_types,
                'work_type' => $work_types
            ] as $field => $options): ?>

                <label><?= ucfirst(str_replace('_', ' ', $field)) ?></label>

                <select class="form-control mb-2" name="<?= $field ?>">

                    <?php foreach ($options as $option): ?>

                        <option value="<?= e($option) ?>"
                            <?= ($edit[$field] ?? '') === $option ? 'selected' : '' ?>>

                            <?= e($option) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            <?php endforeach; ?>

            <label>Deadline</label>

            <input type="date"
                   class="form-control mb-3"
                   name="deadline"
                   value="<?= e($edit['deadline'] ?? '') ?>">

            <button class="btn btn-primary" name="action" value="save">
                Save Job
            </button>

            <?php if ($edit): ?>
                <a class="btn btn-secondary" href="jobs.php">Cancel</a>
            <?php endif; ?>

        </form>

    </div>

<?php endif; ?>

<?php foreach ($jobs as $job): ?>

    <div class="card p-3 mb-3">

        <?php if ($job['score'] > 0): ?>
            <span class="text-success">Recommended for you</span>
        <?php endif; ?>

        <h3><?= e($job['title']) ?></h3>

        <p><?= e($job['company']) ?> | <?= e($job['location']) ?></p>

        <p><?= e($job['job_type']) ?> | <?= e($job['work_type']) ?></p>

        <p><?= nl2br(e($job['description'])) ?></p>

        <h5>Requirements</h5>

        <p><?= nl2br(e($job['requirements'])) ?></p>

        <p>Deadline: <?= e($job['deadline'] ?? 'Open') ?></p>

        <?php

        // Check the current user's application.
        $application = one(
            'SELECT * FROM job_applications
             WHERE job_id = ? AND member_id = ?',

            [$job['id'], $user['id']]
        );

        ?>

        <?php if ($application): ?>

            <p class="alert alert-info">

                Application status: <?= e($application['status']) ?>

            </p>

        <?php elseif (!$job['deadline'] || $job['deadline'] >= date('Y-m-d')): ?>

            <form method="POST" class="mb-3">

                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="job_id" value="<?= e($job['id']) ?>">

                <textarea class="form-control mb-2"
                          name="cover_letter"
                          placeholder="Cover letter"></textarea>

                <button class="btn btn-primary" name="action" value="apply">
                    Apply
                </button>

            </form>

        <?php else: ?>

            <p>Applications are closed.</p>

        <?php endif; ?>

        <?php if (can_manage($user, $job['posted_by'])): ?>

            <form method="POST"
                  onsubmit="return confirm('Delete this job?')">

                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="job_id" value="<?= e($job['id']) ?>">

                <a class="btn btn-secondary" href="?edit=<?= e($job['id']) ?>">
                    Edit
                </a>

                <button class="btn btn-danger" name="action" value="delete">
                    Delete
                </button>

            </form>

            <h4 class="mt-4">Applications</h4>

            <?php

            $applications = rows(
                'SELECT a.*, m.first_name, m.last_name
                 FROM job_applications a
                 JOIN members m ON a.member_id = m.id
                 WHERE a.job_id = ?',

                [$job['id']]
            );

            ?>

            <?php foreach ($applications as $a): ?>

                <div class="border rounded p-3 mb-2">

                    <strong>

                        <?= e($a['first_name'] . ' ' . $a['last_name']) ?>

                    </strong>

                    <p><?= nl2br(e($a['cover_letter'])) ?></p>

                    <form method="POST" class="form-inline">

                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="application_id" value="<?= e($a['id']) ?>">

                        <select class="form-control mr-2" name="status">

                            <?php foreach ($statuses as $status): ?>

                                <option value="<?= e($status) ?>"
                                    <?= $a['status'] === $status ? 'selected' : '' ?>>

                                    <?= e(ucfirst($status)) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                        <button class="btn btn-primary" name="action" value="review">
                            Update Status
                        </button>

                    </form>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>

    </div>

<?php endforeach; ?>

<?php if (!$jobs): ?>
    <p>No jobs found.</p>
<?php endif; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>