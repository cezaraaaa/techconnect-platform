<?php

require_once __DIR__ . '/../../includes/auth.php';

$viewer = require_login();

// Determine which member's profile to display.
$id = get_string('id') === ''
    ? $viewer['id']
    : filter_var(get_string('id'), FILTER_VALIDATE_INT);

if (!$id || $id < 1) {

    http_response_code(404);
    exit('Member not found.');
}

// Retrieve the member's profile.
$stmt = db()->prepare(
    'SELECT id, first_name, last_name, email, profession,
            company, expertise, linkedin_profile, bio,
            profile_photo, experience_years, role, status, created_at
     FROM members WHERE id = ?'
);

$stmt->execute([$id]);

$member = $stmt->fetch(PDO::FETCH_ASSOC);

// Check editing permissions.
$can_edit = $viewer['id'] == $id || $viewer['role'] === 'admin';

if (!$member || (!$can_edit && $member['status'] !== 'active')) {

    http_response_code(404);
    exit('Member not found.');
}

// Retrieve the profile photo.
$photo = profile_photo_url($member['profile_photo']);

// Validate the LinkedIn URL.
$link = $member['linkedin_profile'];

$link_allowed = $link &&
    filter_var($link, FILTER_VALIDATE_URL) &&
    in_array(
        strtolower(parse_url($link, PHP_URL_SCHEME)),
        ['http', 'https'],
        true
    ) &&
    in_array(
        strtolower(parse_url($link, PHP_URL_HOST)),
        ['linkedin.com', 'www.linkedin.com'],
        true
    );

include __DIR__ . '/../../includes/header.php';

?>

<div class="card p-4">

    <div class="row align-items-center">

        <div class="col-md-3 text-center mb-3">

            <?php if ($photo): ?>

                <img class="img-fluid rounded-circle"
                     src="<?= e($photo) ?>"
                     alt="Profile photo"
                     style="width:140px;height:140px;object-fit:cover">

            <?php else: ?>

                <div class="rounded-circle bg-light d-inline-flex
                            align-items-center justify-content-center"
                     style="width:140px;height:140px;font-size:2rem">

                    <?= e(mb_substr($member['first_name'], 0, 1)) ?>

                </div>

            <?php endif; ?>

        </div>

        <div class="col-md-9">

            <h1>
                <?= e($member['first_name'] . ' ' . $member['last_name']) ?>
            </h1>

            <p class="lead">
                <?= e($member['profession'] ?: 'Profession not specified') ?>
            </p>

            <span class="badge badge-secondary">
                <?= e(ucfirst($member['role'])) ?>
            </span>

            <?php if ($can_edit): ?>

                <a class="btn btn-primary ml-2"
                   href="edit_profile.php?id=<?= e($member['id']) ?>">
                    Edit Profile
                </a>

            <?php endif; ?>

        </div>

    </div>

    <hr>

    <h3>About</h3>

    <p><?= nl2br(e($member['bio'] ?: 'No biography yet.')) ?></p>

    <h3>Professional Details</h3>

    <dl class="row">

        <dt class="col-sm-3">Company</dt>

        <dd class="col-sm-9">
            <?= e($member['company'] ?: 'Not specified') ?>
        </dd>

        <dt class="col-sm-3">Expertise</dt>

        <dd class="col-sm-9">
            <?= e($member['expertise'] ?: 'Not specified') ?>
        </dd>

        <dt class="col-sm-3">Experience</dt>

        <dd class="col-sm-9">
            <?= $member['experience_years'] === null
                ? 'Not specified'
                : e($member['experience_years']) . ' years' ?>
        </dd>

        <dt class="col-sm-3">LinkedIn</dt>

        <dd class="col-sm-9">

            <?php if ($link_allowed): ?>

                <a href="<?= e($link) ?>"
                   target="_blank"
                   rel="noopener noreferrer">

                    LinkedIn profile

                </a>

            <?php else: ?>

                Not specified

            <?php endif; ?>

        </dd>

        <?php if ($can_edit): ?>

            <dt class="col-sm-3">Email</dt>

            <dd class="col-sm-9">
                <?= e($member['email']) ?>
            </dd>

            <dt class="col-sm-3">Status</dt>

            <dd class="col-sm-9">
                <?= e($member['status']) ?>
            </dd>

        <?php endif; ?>

    </dl>

</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>