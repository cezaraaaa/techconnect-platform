<?php

require_once __DIR__ . '/../../includes/auth.php';

// Redirect already authenticated users.
if (current_user()) {
    redirect('modules/users/dashboard.php');
}

$email = $error = '';

// Process the login form.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $email = trim(post_string('email'));
    $password = post_string('password');

    // Validate the submitted credentials.
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {

        $error = 'Enter a valid email and password.';

    } else {

        try {

            // Retrieve the member by email.
            $stmt = db()->prepare(
                'SELECT id, first_name, role, status, password
                 FROM members WHERE email = ?'
            );

            $stmt->execute([$email]);

            $member = $stmt->fetch(PDO::FETCH_ASSOC);

            // Verify the email and password.
            if (!$member || !password_verify($password, $member['password'])) {

                $error = 'Invalid email or password.';

            } elseif ($member['status'] !== 'active') {

                $error = 'Your account is not active.';

            } else {

                // Generate a new session ID for security.
                session_regenerate_id(true);

                // Store authenticated user information.
                $_SESSION['user_id'] = $member['id'];
                $_SESSION['role'] = $member['role'];
                $_SESSION['first_name'] = $member['first_name'];

                unset($_SESSION['csrf_token']);

                // Redirect after successful authentication.
                redirect('modules/users/dashboard.php');
            }

        } catch (RuntimeException $exception) {

            $error = 'Login failed. Please try again.';
        }
    }
}

include __DIR__ . '/../../includes/header.php';

?>

<div class="row justify-content-center">
    <div class="col-md-5">

        <div class="card p-4">

            <h2 class="text-center mb-4">Login</h2>

            <?php if (get_string('registered') === '1'): ?>
                <div class="alert alert-success">
                    Account created. You can now log in.
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="login.php">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e(csrf_token()) ?>">

                <div class="form-group">
                    <label for="email">Email Address</label>

                    <input type="email"
                           class="form-control"
                           id="email"
                           name="email"
                           value="<?= e($email) ?>"
                           autocomplete="username"
                           required>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>

                    <input type="password"
                           class="form-control"
                           id="password"
                           name="password"
                           autocomplete="current-password"
                           required>
                </div>

                <button class="btn btn-primary btn-block"
                        type="submit">
                    Login
                </button>

            </form>

            <p class="text-center mt-3 mb-0">
                Don't have an account?
                <a href="register.php">Register</a>
            </p>

        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>