<?php

require_once __DIR__ . '/../../includes/module_helpers.php';

$user = require_login();

$error = '';

$types = [
    'article',
    'tutorial',
    'video',
    'podcast',
    'pdf',
    'presentation'
];

$upload_dir = __DIR__ . '/../../uploads/resources';

// Process resource creation, editing and deletion.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $uploaded = null;

    try {

        // Only mentors and administrators can publish resources.
        must(can_publish($user), 'Access denied.');

        $action = post_string('action');

        $id = post_string('id') !== ''
            ? positive_id(post_string('id'))
            : null;

        // Retrieve an existing resource.
        $old = $id
            ? one('SELECT * FROM resources WHERE id = ?', [$id])
            : null;

        if ($id) {

            must(
                $old && can_manage($user, $old['created_by']),
                'Access denied.'
            );
        }

        // Delete a resource.
        if ($action === 'delete') {

            must($old, 'Resource not found.');

            run_sql(
                'DELETE FROM resources WHERE id = ?',
                [$id]
            );

            // Delete its associated document.
            if (preg_match(
                '~^uploads/resources/[a-f0-9]{32}\.(pdf|pptx)$~D',
                (string) $old['file_path']
            )) {

                @unlink(__DIR__ . '/../../' . $old['file_path']);
            }

        } elseif ($action === 'save') {

            // Retrieve submitted resource information.
            $title = trim(post_string('title'));
            $description = trim(post_string('description'));
            $type = post_string('resource_type');
            $category = trim(post_string('category'));
            $url = trim(post_string('resource_url'));

            // Validate resource information.
            must(
                $title !== '' &&
                strlen($title) <= 255 &&
                strlen($category) <= 100 &&
                in_array($type, $types, true),
                'Complete the required fields.'
            );

            must(
                $url === '' ||
                (strlen($url) <= 255 && valid_url($url)),
                'Enter a valid HTTP(S) URL.'
            );

            // Upload an optional PDF or PPTX document.
            $uploaded = save_document(
                'document',
                $upload_dir,
                [
                    'pdf' => ['application/pdf'],

                    'pptx' => [
                        'application/zip',
                        'application/vnd.openxmlformats-officedocument.presentationml.presentation'
                    ]
                ]
            );

            $path = $uploaded
                ? 'uploads/resources/' . $uploaded
                : ($old['file_path'] ?? null);

            // Require at least one source of content.
            must(
                $url !== '' || $path || $description !== '',
                'Provide content, a URL or a document.'
            );

            $params = [
                $title,
                $description,
                $type,
                $category,
                $url ?: null,
                $path
            ];

            if ($id) {

                // Update an existing resource.
                run_sql(
                    'UPDATE resources
                     SET title = ?,
                         description = ?,
                         resource_type = ?,
                         category = ?,
                         resource_url = ?,
                         file_path = ?
                     WHERE id = ?',

                    array_merge($params, [$id])
                );

            } else {

                // Insert a new resource.
                run_sql(
                    'INSERT INTO resources
                    (
                        title,
                        description,
                        resource_type,
                        category,
                        resource_url,
                        file_path,
                        created_by
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?)',

                    array_merge($params, [$user['id']])
                );
            }

            // Remove the previous document after replacement.
            if ($uploaded && $old && preg_match(
                '~^uploads/resources/[a-f0-9]{32}\.(pdf|pptx)$~D',
                (string) $old['file_path']
            )) {

                @unlink(__DIR__ . '/../../' . $old['file_path']);
            }

        } else {

            throw new RuntimeException('Invalid action.');
        }

        redirect('modules/resources/resources.php');

    } catch (RuntimeException $exception) {

        // Remove the uploaded document if the operation failed.
        if ($uploaded) {

            @unlink($upload_dir . '/' . $uploaded);
        }

        $error = $exception instanceof PDOException
            ? 'Could not save the resource.'
            : $exception->getMessage();
    }
}

// Retrieve search and filter parameters.
$search = get_string('search');
$type = get_string('type');
$category = get_string('category');

$sql = 'SELECT * FROM resources WHERE 1=1';

$params = [];

// Search by title or description.
if ($search !== '') {

    $sql .= ' AND (title LIKE ? OR description LIKE ?)';

    $params = array_fill(0, 2, '%' . $search . '%');
}

// Filter by resource type.
if (in_array($type, $types, true)) {

    $sql .= ' AND resource_type = ?';

    $params[] = $type;
}

// Filter by category.
if ($category !== '') {

    $sql .= ' AND category LIKE ?';

    $params[] = '%' . $category . '%';
}

// Retrieve resources from the database.
$resources = rows(
    $sql . ' ORDER BY created_at DESC',
    $params
);

// Retrieve the selected resource for editing.
$edit = ctype_digit(get_string('edit'))
    ? one(
        'SELECT * FROM resources WHERE id = ?',
        [get_string('edit')]
    )
    : null;

// Verify editing permissions.
if ($edit && !can_manage($user, $edit['created_by'])) {

    $edit = null;
}

include __DIR__ . '/../../includes/header.php';

?>

<h1 class="mb-4">Resource Hub</h1>

<?php if ($error): ?>

    <div class="alert alert-danger">
        <?= e($error) ?>
    </div>

<?php endif; ?>

<form method="GET" class="card p-3 mb-4">

    <div class="form-row">

        <div class="col-md">

            <label for="search">Search</label>

            <input id="search"
                   class="form-control"
                   name="search"
                   value="<?= e($search) ?>">

        </div>

        <div class="col-md">

            <label for="type">Type</label>

            <select id="type"
                    class="form-control"
                    name="type">

                <option value="">All types</option>

                <?php foreach ($types as $t): ?>

                    <option value="<?= e($t) ?>"
                        <?= $t === $type ? 'selected' : '' ?>>

                        <?= e(ucfirst($t)) ?>

                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="col-md">

            <label for="category">Category</label>

            <input id="category"
                   class="form-control"
                   name="category"
                   value="<?= e($category) ?>">

        </div>

    </div>

    <div class="mt-3">

        <button class="btn btn-primary" type="submit">
            Search
        </button>

        <a class="btn btn-outline-secondary" href="resources.php">
            Reset
        </a>

    </div>

</form>

<?php if (can_publish($user)): ?>

    <div class="card p-3 mb-4">

        <h2><?= $edit ? 'Edit Resource' : 'Add Resource' ?></h2>

        <form method="POST" enctype="multipart/form-data">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e(csrf_token()) ?>">

            <input type="hidden"
                   name="action"
                   value="save">

            <input type="hidden"
                   name="id"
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

                <label for="description">
                    Description / Article Text
                </label>

                <textarea id="description"
                          class="form-control"
                          name="description"
                          rows="3"><?= e($edit['description'] ?? '') ?></textarea>

            </div>

            <div class="form-row">

                <div class="form-group col-md-6">

                    <label for="resource_type">Resource Type</label>

                    <select id="resource_type"
                            class="form-control"
                            name="resource_type">

                        <?php foreach ($types as $t): ?>

                            <option value="<?= e($t) ?>"
                                <?= $t === ($edit['resource_type'] ?? '')
                                    ? 'selected' : '' ?>>

                                <?= e(ucfirst($t)) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="form-group col-md-6">

                    <label for="edit_category">Category</label>

                    <input id="edit_category"
                           class="form-control"
                           name="category"
                           maxlength="100"
                           value="<?= e($edit['category'] ?? '') ?>">

                </div>

            </div>

            <div class="form-group">

                <label for="resource_url">External URL</label>

                <input id="resource_url"
                       type="url"
                       class="form-control"
                       name="resource_url"
                       maxlength="255"
                       value="<?= e($edit['resource_url'] ?? '') ?>">

            </div>

            <div class="form-group">

                <label for="document">PDF or PPTX (max 5 MB)</label>

                <input id="document"
                       class="form-control-file"
                       type="file"
                       name="document"
                       accept=".pdf,.pptx">

            </div>

            <button class="btn btn-primary" type="submit">
                Save
            </button>

            <?php if ($edit): ?>

                <a href="resources.php" class="btn btn-outline-secondary">
                    Cancel
                </a>

            <?php endif; ?>

        </form>

    </div>

<?php endif; ?>

<div class="row">

    <?php foreach ($resources as $r): ?>

        <div class="col-md-4 mb-3">

            <div class="card h-100 p-3">

                <span class="badge badge-secondary align-self-start">

                    <?= e($r['resource_type']) ?>

                </span>

                <h4 class="mt-2">

                    <?= e($r['title']) ?>

                </h4>

                <p class="text-muted">

                    <?= e($r['category']) ?>

                </p>

                <p>

                    <?= nl2br(e($r['description'])) ?>

                </p>

                <div class="mt-auto">

                    <?php if ($r['resource_url'] && valid_url($r['resource_url'])): ?>

                        <a class="btn btn-primary btn-sm"
                           href="<?= e($r['resource_url']) ?>"
                           target="_blank"
                           rel="noopener noreferrer">

                            Open Resource

                        </a>

                    <?php endif; ?>

                    <?php if (preg_match(
                        '~^uploads/resources/[a-f0-9]{32}\.(pdf|pptx)$~D',
                        (string) $r['file_path']
                    )): ?>

                        <a class="btn btn-outline-primary btn-sm"
                           href="<?= e(BASE_URL . $r['file_path']) ?>"
                           download>

                            Download

                        </a>

                    <?php endif; ?>

                    <?php if (can_manage($user, $r['created_by'])): ?>

                        <a class="btn btn-outline-secondary btn-sm"
                           href="?edit=<?= e($r['id']) ?>">

                            Edit

                        </a>

                        <form method="POST"
                              class="d-inline"
                              onsubmit="return confirm('Delete this resource?')">

                            <input type="hidden"
                                   name="csrf_token"
                                   value="<?= e(csrf_token()) ?>">

                            <input type="hidden"
                                   name="action"
                                   value="delete">

                            <input type="hidden"
                                   name="id"
                                   value="<?= e($r['id']) ?>">

                            <button class="btn btn-outline-danger btn-sm"
                                    type="submit">

                                Delete

                            </button>

                        </form>

                    <?php endif; ?>

                </div>

            </div>

        </div>

    <?php endforeach; ?>

</div>

<?php if (!$resources): ?>

    <p>No resources found.</p>

<?php endif; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>