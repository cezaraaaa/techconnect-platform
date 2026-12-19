<?php

require_once __DIR__ . '/../../includes/auth.php';

$viewer = require_login();
$is_admin = $viewer['role'] === 'admin';
$error = '';

// Only administrators can delete other accounts.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();
    require_role('admin');

    $delete_id = filter_var(post_string('delete_id'), FILTER_VALIDATE_INT);

    if (!$delete_id || $delete_id < 1 || $delete_id == $viewer['id']) {

        $error = 'Invalid account selection. You cannot delete your own account.';

    } else {

        try {

            $database = db();

            $stmt = $database->prepare(
                'SELECT profile_photo FROM members WHERE id = ?'
            );

            $stmt->execute([$delete_id]);
            $deleted = $stmt->fetch(PDO::FETCH_ASSOC);

            // Delete the member and associated records.
            $stmt = $database->prepare(
                'DELETE FROM members WHERE id = ?'
            );

            $stmt->execute([$delete_id]);

            if ($deleted && profile_photo_url($deleted['profile_photo'])) {
                @unlink(__DIR__ . '/../../' . $deleted['profile_photo']);
            }

            redirect('modules/users/members.php?deleted=1');

        } catch (PDOException $exception) {

            $error = 'Could not delete the member.';
        }
    }
}

// Retrieve search and filter parameters.
$search = get_string('search');
$profession = get_string('profession');
$company = get_string('company');
$status = get_string('status');

$sort = get_string('sort') === 'newest' ? 'newest' : 'name';

$conditions = [];
$params = [];

// Restrict visibility according to the user's role.
if (!$is_admin) {

    $conditions[] = "status = 'active'";

} elseif (in_array($status, ['active', 'pending', 'inactive'], true)) {

    $conditions[] = 'status = ?';
    $params[] = $status;
}

// Search by name, profession or expertise.
if ($search !== '') {

    $conditions[] = "(CONCAT(first_name, ' ', last_name) LIKE ?
                      OR profession LIKE ?
                      OR expertise LIKE ?)";

    $params = array_merge(
        $params,
        array_fill(0, 3, '%' . $search . '%')
    );
}

if ($profession !== '') {

    $conditions[] = 'profession LIKE ?';
    $params[] = '%' . $profession . '%';
}

if ($company !== '') {

    $conditions[] = 'company LIKE ?';
    $params[] = '%' . $company . '%';
}

// Build the SQL conditions and sorting order.
$where = $conditions
    ? ' WHERE ' . implode(' AND ', $conditions)
    : '';

$order = $sort === 'newest'
    ? 'created_at DESC, id DESC'
    : 'last_name, first_name, id';

$database = db();

// Calculate pagination.
$stmt = $database->prepare(
    'SELECT COUNT(*) FROM members' . $where
);

$stmt->execute($params);

$total = (int) $stmt->fetchColumn();

$per_page = 9;
$pages = max(1, (int) ceil($total / $per_page));

$page = filter_var(get_string('page'), FILTER_VALIDATE_INT) ?: 1;
$page = min($pages, max(1, $page));

$offset = ($page - 1) * $per_page;

// Retrieve the members for the current page.
$stmt = $database->prepare(
    'SELECT id, first_name, last_name, profession,
            company, role, status, profile_photo
     FROM members' . $where . ' ORDER BY ' . $order .
    ' LIMIT ' . $per_page . ' OFFSET ' . $offset
);

$stmt->execute($params);

$members = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Preserve filters during pagination.
$filters = [
    'search' => $search,
    'profession' => $profession,
    'company' => $company,
    'status' => $is_admin ? $status : '',
    'sort' => $sort
];

include __DIR__ . '/../../includes/header.php';

?>

<h1 class="mb-4">Member Directory</h1>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger">
        <?= e($error) ?>
    </div>
<?php endif; ?>

<?php if ($is_admin && get_string('deleted') === '1'): ?>
    <div class="alert alert-success">
        Member deleted.
    </div>
<?php endif; ?>

<form method="GET" class="card p-3 mb-4">

    <div class="form-row">

        <?php foreach ([
            'search' => 'Name or skills',
            'profession' => 'Profession',
            'company' => 'Company'
        ] as $name => $label): ?>

            <div class="form-group col-md">

                <label for="<?= e($name) ?>">
                    <?= e($label) ?>
                </label>

                <input class="form-control"
                       id="<?= e($name) ?>"
                       name="<?= e($name) ?>"
                       value="<?= e($filters[$name]) ?>">

            </div>

        <?php endforeach; ?>

        <?php if ($is_admin): ?>

            <div class="form-group col-md">

                <label for="status">Status</label>

                <select class="form-control" id="status" name="status">

                    <option value="">All</option>

                    <?php foreach (['active', 'pending', 'inactive'] as $option): ?>

                        <option value="<?= e($option) ?>"
                            <?= $status === $option ? 'selected' : '' ?>>

                            <?= e(ucfirst($option)) ?>

                        </option>

                    <?php endforeach; ?>

                </select>
            </div>

        <?php endif; ?>

        <div class="form-group col-md">

            <label for="sort">Sort</label>

            <select class="form-control" id="sort" name="sort">

                <option value="name"
                    <?= $sort === 'name' ? 'selected' : '' ?>>
                    Name
                </option>

                <option value="newest"
                    <?= $sort === 'newest' ? 'selected' : '' ?>>
                    Newest
                </option>

            </select>
        </div>

    </div>

    <div>
        <button class="btn btn-primary" type="submit">
            Search
        </button>

        <a class="btn btn-outline-secondary" href="members.php">
            Reset
        </a>
    </div>

</form>

<p class="text-muted">
    <?= e($total) ?> members found
</p>

<div class="row">

    <?php foreach ($members as $member): ?>

        <div class="col-md-4 mb-4">

            <div class="card h-100 p-3">

                <?php if ($photo = profile_photo_url($member['profile_photo'])): ?>

                    <img src="<?= e($photo) ?>"
                         alt="Profile photo"
                         class="rounded-circle mb-2"
                         style="width:64px;height:64px;object-fit:cover">

                <?php endif; ?>

                <h4>
                    <?= e($member['first_name'] . ' ' . $member['last_name']) ?>
                </h4>

                <p>
                    <?= e($member['profession'] ?: 'Profession not specified') ?>

                    <br>

                    <span class="text-muted">
                        <?= e($member['company']) ?>
                    </span>
                </p>

                <p>

                    <span class="badge badge-secondary">
                        <?= e($member['role']) ?>
                    </span>

                    <?php if ($is_admin): ?>

                        <span class="badge badge-info">
                            <?= e($member['status']) ?>
                        </span>

                    <?php endif; ?>

                </p>

                <div class="mt-auto">

                    <a class="btn btn-primary btn-sm"
                       href="profile.php?id=<?= e($member['id']) ?>">
                        View Profile
                    </a>

                    <?php if ($is_admin): ?>

                        <a class="btn btn-outline-secondary btn-sm"
                           href="edit_profile.php?id=<?= e($member['id']) ?>">
                            Edit
                        </a>

                        <?php if ($viewer['id'] != $member['id']): ?>

                            <form method="POST"
                                  class="d-inline"
                                  onsubmit="return confirm('Delete this account and its dependent records?');">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= e(csrf_token()) ?>">

                                <input type="hidden"
                                       name="delete_id"
                                       value="<?= e($member['id']) ?>">

                                <button class="btn btn-outline-danger btn-sm"
                                        type="submit">
                                    Delete
                                </button>

                            </form>

                        <?php endif; ?>

                    <?php endif; ?>

                </div>

            </div>

        </div>

    <?php endforeach; ?>

</div>

<?php if (!$members): ?>

    <p>No members match your search.</p>

<?php endif; ?>

<?php if ($pages > 1): ?>

    <nav aria-label="Member pages" class="mb-4">

        <ul class="pagination justify-content-center">

            <?php for ($i = max(1, $page - 3); $i <= min($pages, $page + 3); $i++): ?>

                <li class="page-item <?= $i === $page ? 'active' : '' ?>">

                    <a class="page-link"
                       href="?<?= e(http_build_query(array_merge($filters, ['page' => $i]))) ?>">

                        <?= $i ?>

                    </a>

                </li>

            <?php endfor; ?>

        </ul>

    </nav>

<?php endif; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>