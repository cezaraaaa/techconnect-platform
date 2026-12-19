<?php

// Load authentication functions and retrieve the current user.
require_once __DIR__ . '/auth.php';
$nav_user = current_user();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WomenTechPower</title>

    <link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/style.css">
</head>

<body>

    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container">

            <a class="navbar-brand" href="<?= BASE_URL ?>index.php">
                WomenTechPower
            </a>

            <button class="navbar-toggler" 
                    type="button"
                    data-toggle="collapse"
                    data-target="#navbarNav"
                    aria-controls="navbarNav"
                    aria-expanded="false"
                    aria-label="Toggle navigation">

                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ml-auto align-items-lg-center">
                    <li class="nav-item">
                        <a class="nav-link" href="<?= BASE_URL ?>index.php">
                            Home
                        </a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link" href="<?= BASE_URL ?>modules/users/members.php">
                            Members
                        </a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link" href="<?= BASE_URL ?>modules/resources/resources.php">
                            Resources
                        </a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link" href="<?= BASE_URL ?>modules/events/events.php">
                            Events
                        </a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link" href="<?= BASE_URL ?>modules/mentorship/mentorship.php">
                            Mentorship
                        </a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link" href="<?= BASE_URL ?>modules/jobs/jobs.php">
                            Jobs
                        </a>
                    </li>

                   
                    <?php if ($nav_user): ?>

                        <li class="nav-item">
                            <a class="nav-link" href="<?= BASE_URL ?>modules/users/dashboard.php">
                                Dashboard
                            </a>
                        </li>

                        <li class="nav-item">
                            <a class="nav-link" href="<?= BASE_URL ?>modules/users/profile.php">
                                Profile
                            </a>
                        </li>

                        <li class="nav-item">
                            <form method="POST" action="<?= BASE_URL ?>modules/users/logout.php">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= e(csrf_token()) ?>">

                                <button type="submit"
                                        class="btn btn-sm btn-outline-light ml-lg-2">
                                    Logout
                                </button>

                            </form>
                        </li>

                    <?php else: ?>

                        <li class="nav-item">
                            <a class="nav-link" href="<?= BASE_URL ?>modules/users/login.php">
                                Login
                            </a>
                        </li>

                        <li class="nav-item">
                            <a class="nav-link" href="<?= BASE_URL ?>modules/users/register.php">
                                Register
                            </a>
                        </li>

                    <?php endif; ?>

                </ul>
            </div>

        </div>
    </nav>

    <main class="container mt-4">