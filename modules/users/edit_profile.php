<?php

require_once __DIR__ . '/../../includes/auth.php';

$viewer = require_login();

$id = get_string('id') === ''
    ? $viewer['id']
    : filter_var(get_string('id'), FILTER_VALIDATE_INT);

// Only the profile owner or an administrator can edit it.
if (!$id || $id < 1 ||
    ($id != $viewer['id'] && $viewer['role'] !== 'admin')) {

    http_response_code(403);
    exit('Access denied.');
}

// Administrators can manage other members' roles and statuses.
$manage_account = $viewer['role'] === 'admin' && $id != $viewer['id'];

// Retrieve the current profile.
$stmt = db()->prepare(
    'SELECT id, first_name, last_name, email, profession,
            company, expertise, linkedin_profile, bio,
            profile_photo, experience_years, role, status
     FROM members WHERE id = ?'
);

$stmt->execute([$id]);

$member = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$member) {

    http_response_code(404);
    exit('Member not found.');
}

$error = '';

// Process profile updates.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $fields = [
        'first_name',
        'last_name',
        'email',
        'profession',
        'company',
        'expertise',
        'linkedin_profile',
        'bio',
        'experience_years'
    ];

    foreach ($fields as $field) {

        $member[$field] = trim(post_string($field));
    }

    if ($manage_account) {

        $member['role'] = post_string('role');
        $member['status'] = post_string('status');
    }

    // Validate experience years.
    $experience = $member['experience_years'] === ''
        ? null
        : filter_var(
            $member['experience_years'],
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 0,
                    'max_range' => 100
                ]
            ]
        );

    $link = $member['linkedin_profile'];

    // Validate the submitted profile information.
    if (!$member['first_name'] ||
        !$member['last_name'] ||
        !filter_var($member['email'], FILTER_VALIDATE_EMAIL)) {

        $error = 'First name, last name and a valid email are required.';

    } elseif (
        strlen($member['first_name']) > 50 ||
        strlen($member['last_name']) > 50 ||
        strlen($member['email']) > 100 ||
        strlen($member['profession']) > 100 ||
        strlen($member['company']) > 100 ||
        strlen($link) > 255 ||
        strlen($member['bio']) > 10000 ||
        strlen($member['expertise']) > 10000
    ) {

        $error = 'One or more fields are too long.';

    } elseif ($experience === false) {

        $error = 'Experience must be a whole number between 0 and 100.';

    } elseif (
        $link !== '' &&
        (
            !filter_var($link, FILTER_VALIDATE_URL) ||
            !in_array(
                strtolower(parse_url($link, PHP_URL_SCHEME)),
                ['http', 'https'],
                true
            ) ||
            !in_array(
                strtolower(parse_url($link, PHP_URL_HOST)),
                ['linkedin.com', 'www.linkedin.com'],
                true
            )
        )
    ) {

        $error = 'Enter a valid LinkedIn profile URL.';

    } elseif (
        $manage_account &&
        (
            !in_array($member['role'], ['member', 'mentor', 'admin'], true) ||
            !in_array($member['status'], ['active', 'pending', 'inactive'], true)
        )
    ) {

        $error = 'Invalid role or status.';
    }

    // Process the optional profile photo upload.
    $new_photo = null;

    if ($error === '' &&
        isset($_FILES['profile_photo']) &&
        $_FILES['profile_photo']['error'] !== UPLOAD_ERR_NO_FILE) {

        $file = $_FILES['profile_photo'];

        if ($file['error'] !== UPLOAD_ERR_OK ||
            $file['size'] > 2 * 1024 * 1024 ||
            !is_uploaded_file($file['tmp_name'])) {

            $error = 'Upload an image smaller than 2 MB.';

        } else {

            $image = @getimagesize($file['tmp_name']);

            $types = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);

            // Validate the actual image format and dimensions.
            if (!$image ||
                !isset($types[$mime]) ||
                $image['mime'] !== $mime ||
                $image[0] > 4000 ||
                $image[1] > 4000) {

                $error = 'Only JPG, PNG or WebP images up to 4000 x 4000 are allowed.';

            } else {

                $directory = __DIR__ . '/../../uploads/profiles/';

                // Generate a unique filename.
                $filename = bin2hex(random_bytes(16)) . '.' . $types[$mime];

                if (
                    (!is_dir($directory) && !mkdir($directory, 0755, true)) ||
                    !move_uploaded_file(
                        $file['tmp_name'],
                        $directory . $filename
                    )
                ) {

                    $error = 'Could not save your profile photo.';

                } else {

                    $new_photo = 'uploads/profiles/' . $filename;
                }
            }
        }
    }

    // Update the profile in the database.
    if ($error === '') {

        try {

            $stmt = db()->prepare(
                'UPDATE members
                 SET first_name = ?,
                     last_name = ?,
                     email = ?,
                     profession = ?,
                     company = ?,
                     expertise = ?,
                     linkedin_profile = ?,
                     bio = ?,
                     experience_years = ?,
                     profile_photo = ?,
                     role = ?,
                     status = ?
                 WHERE id = ?'
            );

            $stmt->execute([
                $member['first_name'],
                $member['last_name'],
                $member['email'],
                $member['profession'],
                $member['company'],
                $member['expertise'],
                $link,
                $member['bio'],
                $experience,
                $new_photo ?? $member['profile_photo'],
                $member['role'],
                $member['status'],
                $id
            ]);

            // Delete the previous photo after a successful update.
            if ($new_photo && profile_photo_url($member['profile_photo'])) {

                $old_file = __DIR__ . '/../../' . $member['profile_photo'];

                if (is_file($old_file)) {

                    @unlink($old_file);
                }
            }

            redirect('modules/users/profile.php?id=' . $id);

        } catch (PDOException $exception) {

            $error = $exception->getCode() === '23000'
                ? 'This email is already used by another account.'
                : 'Could not save the profile.';
        }
    }

    // Remove the uploaded file if the update failed.
    if ($error !== '' && $new_photo) {

        @unlink(__DIR__ . '/../../' . $new_photo);
    }
}

include __DIR__ . '/../../includes/header.php';

?>

<div class="row justify-content-center">

    <div class="col-lg-8">

        <div class="card p-4">

            <h2 class="mb-4">Edit Professional Profile</h2>

            <?php if ($error !== ''): ?>

                <div class="alert alert-danger">
                    <?= e($error) ?>
                </div>

            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e(csrf_token()) ?>">

                <div class="form-row">

                    <?php foreach ([
                        'first_name' => 'First Name',
                        'last_name' => 'Last Name'
                    ] as $name => $label): ?>

                        <div class="form-group col-md-6">

                            <label for="<?= e($name) ?>">
                                <?= e($label) ?>
                            </label>

                            <input class="form-control"
                                   id="<?= e($name) ?>"
                                   name="<?= e($name) ?>"
                                   maxlength="50"
                                   value="<?= e($member[$name]) ?>"
                                   required>

                        </div>

                    <?php endforeach; ?>

                </div>

                <div class="form-group">

                    <label for="email">Email</label>

                    <input type="email"
                           class="form-control"
                           id="email"
                           name="email"
                           maxlength="100"
                           value="<?= e($member['email']) ?>"
                           required>

                </div>

                <div class="form-row">

                    <?php foreach ([
                        'profession' => 'Profession',
                        'company' => 'Company'
                    ] as $name => $label): ?>

                        <div class="form-group col-md-6">

                            <label for="<?= e($name) ?>">
                                <?= e($label) ?>
                            </label>

                            <input class="form-control"
                                   id="<?= e($name) ?>"
                                   name="<?= e($name) ?>"
                                   maxlength="100"
                                   value="<?= e($member[$name]) ?>">

                        </div>

                    <?php endforeach; ?>

                </div>

                <div class="form-group">

                    <label for="expertise">
                        Skills (separate with commas)
                    </label>

                    <textarea class="form-control"
                              id="expertise"
                              name="expertise"
                              rows="3"><?= e($member['expertise']) ?></textarea>

                </div>

                <div class="form-group">

                    <label for="bio">Biography</label>

                    <textarea class="form-control"
                              id="bio"
                              name="bio"
                              rows="4"><?= e($member['bio']) ?></textarea>

                </div>

                <div class="form-group">

                    <label for="experience_years">
                        Years of Experience
                    </label>

                    <input type="number"
                           class="form-control"
                           id="experience_years"
                           name="experience_years"
                           min="0"
                           max="100"
                           value="<?= e($member['experience_years']) ?>">

                </div>

                <div class="form-group">

                    <label for="linkedin_profile">
                        LinkedIn Profile
                    </label>

                    <input type="url"
                           class="form-control"
                           id="linkedin_profile"
                           name="linkedin_profile"
                           maxlength="255"
                           value="<?= e($member['linkedin_profile']) ?>">

                </div>

                <div class="form-group">

                    <label for="profile_photo">
                        Profile Photo (optional, max 2 MB)
                    </label>

                    <input type="file"
                           class="form-control-file"
                           id="profile_photo"
                           name="profile_photo"
                           accept="image/jpeg,image/png,image/webp">

                </div>

                <?php if ($manage_account): ?>

                    <div class="form-row">

                        <?php foreach ([
                            'role' => ['member', 'mentor', 'admin'],
                            'status' => ['active', 'pending', 'inactive']
                        ] as $name => $options): ?>

                            <div class="form-group col-md-6">

                                <label for="<?= e($name) ?>">
                                    <?= e(ucfirst($name)) ?>
                                </label>

                                <select class="form-control"
                                        id="<?= e($name) ?>"
                                        name="<?= e($name) ?>">

                                    <?php foreach ($options as $option): ?>

                                        <option value="<?= e($option) ?>"
                                            <?= $member[$name] === $option ? 'selected' : '' ?>>

                                            <?= e(ucfirst($option)) ?>

                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

                <button type="submit" class="btn btn-primary">

                    Save Changes

                </button>

                <a class="btn btn-outline-secondary"
                   href="profile.php?id=<?= e($id) ?>">

                    Cancel

                </a>

            </form>

        </div>

    </div>

</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>