<?php

require_once __DIR__ . '/../../includes/auth.php';

$user = require_login();
$database = db();

// Calculate the current user's activity.
$queries = [

    'Events' =>
        "SELECT COUNT(*)
         FROM event_registrations
         WHERE member_id = ? AND status = 'confirmed'",

    'Mentorships' =>
        "SELECT COUNT(*)
         FROM mentorships
         WHERE (mentor_id = ? OR mentee_id = ?)
         AND status = 'active'",

    'Job applications' =>
        'SELECT COUNT(*)
         FROM job_applications
         WHERE member_id = ?'
];

$statistics = [];

foreach ($queries as $label => $sql) {

    $stmt = $database->prepare($sql);

    $stmt->execute(
        $label === 'Mentorships'
            ? [$user['id'], $user['id']]
            : [$user['id']]
    );

    $statistics[$label] = (int) $stmt->fetchColumn();
}

// Convert comma-separated expertise into individual skills.
function skills($text) {

    return array_filter(
        array_map(
            'trim',
            explode(',', mb_strtolower((string) $text))
        )
    );
}

// Retrieve potential connections.
$stmt = $database->prepare(
    "SELECT id, first_name, last_name, profession, company, expertise
     FROM members
     WHERE id <> ? AND status = 'active'"
);

$stmt->execute([$user['id']]);

$recommendations = [];

$my_skills = skills($user['expertise']);

// Calculate a compatibility score for every member.
while ($candidate = $stmt->fetch(PDO::FETCH_ASSOC)) {

    $score = 0;
    $reasons = [];

    // Add points for the same profession.
    if (!empty($user['profession']) &&
        strcasecmp(
            $user['profession'],
            (string) $candidate['profession']
        ) === 0) {

        $score += 3;

        $reasons[] = 'Same profession';
    }

    // Add points for the same company.
    if (!empty($user['company']) &&
        strcasecmp(
            $user['company'],
            (string) $candidate['company']
        ) === 0) {

        $score += 2;

        $reasons[] = 'Same company';
    }

    // Find shared skills.
    $shared = array_unique(
        array_intersect(
            $my_skills,
            skills($candidate['expertise'])
        )
    );

    if ($shared) {

        $score += count($shared);

        $reasons[] = 'Shared skills: ' . implode(', ', $shared);
    }

    // Store matching candidates.
    if ($score > 0) {

        $candidate['score'] = $score;

        $candidate['reason'] = implode(' | ', $reasons);

        $recommendations[] = $candidate;
    }
}

// Sort recommendations from highest to lowest score.
usort($recommendations, function ($a, $b) {

    return $b['score'] <=> $a['score'];
});

// Display the six best recommendations.
$recommendations = array_slice($recommendations, 0, 6);

// Calculate additional statistics for administrators.
$admin_statistics = [];

if ($user['role'] === 'admin') {

    $tables = [
        'Members' => 'members',
        'Resources' => 'resources',
        'Events' => 'events',
        'Jobs' => 'jobs'
    ];

    foreach ($tables as $label => $table) {

        $admin_statistics[$label] = (int) $database
            ->query('SELECT COUNT(*) FROM ' . $table)
            ->fetchColumn();
    }
}

include __DIR__ . '/../../includes/header.php';

?>

<div class="mb-4">

    <h1>Welcome, <?= e($user['first_name']) ?>!</h1>

    <p class="lead">
        <?= e(ucfirst($user['role'])) ?> dashboard
    </p>

    <a class="btn btn-primary" href="profile.php">
        My Profile
    </a>

    <a class="btn btn-outline-secondary" href="edit_profile.php">
        Edit Profile
    </a>

</div>

<h2>My Activity</h2>

<div class="row mb-4">

    <?php foreach ($statistics as $label => $count): ?>

        <div class="col-md-4 mb-3">

            <div class="card p-3">

                <h5><?= e($label) ?></h5>

                <p class="display-4 mb-0">
                    <?= $count ?>
                </p>

            </div>

        </div>

    <?php endforeach; ?>

</div>

<?php if ($admin_statistics): ?>

    <h2>Platform Overview</h2>

    <div class="row mb-4">

        <?php foreach ($admin_statistics as $label => $count): ?>

            <div class="col-md-3 mb-3">

                <div class="card p-3">

                    <h5><?= e($label) ?></h5>

                    <p class="display-4 mb-0">

                        <?= $count ?>

                    </p>

                </div>

            </div>

        <?php endforeach; ?>

    </div>

    <a class="btn btn-outline-primary mb-4"
       href="members.php">

        Manage Members

    </a>

<?php endif; ?>

<h2>Recommended Connections</h2>

<?php if (!$recommendations): ?>

    <p>
        No matching members yet. Complete your professional
        profile or explore the member directory.
    </p>

    <a class="btn btn-outline-primary" href="members.php">

        Explore Members

    </a>

<?php else: ?>

    <div class="row">

        <?php foreach ($recommendations as $candidate): ?>

            <div class="col-md-4 mb-3">

                <div class="card p-3 h-100">

                    <h4>

                        <?= e($candidate['first_name'] . ' ' . $candidate['last_name']) ?>

                    </h4>

                    <p><?= e($candidate['profession']) ?></p>

                    <p class="text-muted">

                        <?= e($candidate['reason']) ?>

                    </p>

                    <a class="btn btn-primary btn-sm mt-auto"
                       href="profile.php?id=<?= e($candidate['id']) ?>">

                        View Profile

                    </a>

                </div>

            </div>

        <?php endforeach; ?>

    </div>

<?php endif; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>