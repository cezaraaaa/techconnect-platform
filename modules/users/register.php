<?php

require_once __DIR__ . '/../../includes/auth.php';

// Redirect users who are already logged in.
if (current_user()) {
    redirect('modules/users/dashboard.php');
}

$first_name = $last_name = $email = $error = '';

// Process the registration form.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    // Retrieve submitted data.
    $first_name = trim(post_string('first_name'));
    $last_name = trim(post_string('last_name'));
    $email = trim(post_string('email'));
    $password = post_string('password');
    $confirm_password = post_string('confirm_password');

    // Validate required fields.
    if ($first_name === '' || $last_name === '' || $email === '' ||
        $password === '' || $confirm_password === '') {

        $error = 'Please complete all fields.';

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = 'Please enter a valid email address.';

    } elseif (strlen($first_name) > 50 || strlen($last_name) > 50 ||
        strlen($email) > 100) {

        $error = 'The name or email is too long.';

    } elseif (strlen($password) < 8 || strlen($password) > 72 ||
        strpos($password, "\0") !== false) {

        $error = 'Choose a password between 8 and 72 bytes.';

    } elseif ($password !== $confirm_password) {

        $error = 'Passwords do not match.';

    } else {

        try {
            // Connect to the database.
            $database = db();

            // Check whether the email already exists.
            $stmt = $database->prepare(
                'SELECT id FROM members WHERE email = ?'
            );

            $stmt->execute([$email]);

            if ($stmt->fetch()) {

                $error = 'An account with this email already exists.';

            } else {

                // Hash the password before storing it.
                $hashed_password = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                // Insert the new member into the database.
                $stmt = $database->prepare(
                    'INSERT INTO members
                    (first_name, last_name, email, password)
                    VALUES (?, ?, ?, ?)'
                );

                $stmt->execute([
                    $first_name,
                    $last_name,
                    $email,
                    $hashed_password
                ]);

                // Redirect after successful registration.
                redirect('modules/users/login.php?registered=1');
            }

        } catch (PDOException $exception) {

            $error = $exception->getCode() === '23000'
                ? 'An account with this email already exists.'
                : 'Registration failed. Please try again.';

        } catch (RuntimeException $exception) {

            $error = 'Database connection failed.';
        }
    }
}

include __DIR__ . '/../../includes/header.php';

?>

<!-- Registration form -->
<div class="row justify-content-center">
    <div class="col-md-6">

        <div class="card p-4">

            <h2 class="text-center mb-4">Create an Account</h2>

            <!-- Display validation errors -->
            <?php if ($error !== ''): ?>
                <div class="alert alert-danger">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="register.php">

                <!-- Security token -->
                <input type="hidden"
                       name="csrf_token"
                       value="<?= e(csrf_token()) ?>">

                <!-- First name -->
                <div class="form-group">
                    <label for="first_name">First Name</label>

                    <input type="text"
                           class="form-control"
                           id="first_name"
                           name="first_name"
                           maxlength="50"
                           value="<?= e($first_name) ?>"
                           required>
                </div>

                <!-- Last name -->
                <div class="form-group">
                    <label for="last_name">Last Name</label>

                    <input type="text"
                           class="form-control"
                           id="last_name"
                           name="last_name"
                           maxlength="50"
                           value="<?= e($last_name) ?>"
                           required>
                </div>

                <!-- Email -->
                <div class="form-group">
                    <label for="email">Email Address</label>

                    <input type="email"
                           class="form-control"
                           id="email"
                           name="email"
                           maxlength="100"
                           value="<?= e($email) ?>"
                           required>
                </div>

                <!-- Password -->
                <div class="form-group">
                    <label for="password">Password</label>

                    <input type="password"
                           class="form-control"
                           id="password"
                           name="password"
                           minlength="8"
                           autocomplete="new-password"
                           required>
                </div>

                <!-- Confirm password -->
                <div class="form-group">
                    <label for="confirm_password">
                        Confirm Password
                    </label>

                    <input type="password"
                           class="form-control"
                           id="confirm_password"
                           name="confirm_password"
                           autocomplete="new-password"
                           required>
                </div>

                <button class="btn btn-primary btn-block"
                        type="submit">
                    Register
                </button>

            </form>

            <p class="text-center mt-3 mb-0">
                Already have an account?
                <a href="login.php">Login</a>
            </p>

        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>