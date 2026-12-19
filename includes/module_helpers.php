<?php

require_once __DIR__ . '/auth.php';

// Check publishing permissions.
function can_publish($user) {

    return in_array($user['role'], ['admin', 'mentor'], true);
}

// Check editing and deleting permissions.
function can_manage($user, $owner) {

    return $user['role'] === 'admin' ||
        (can_publish($user) &&
         $owner !== null &&
         $user['id'] == $owner);
}

// Validate external URLs.
function valid_url($url) {

    return filter_var($url, FILTER_VALIDATE_URL) &&
        in_array(
            strtolower(parse_url($url, PHP_URL_SCHEME)),
            ['http', 'https'],
            true
        );
}

// Validate a positive database ID.
function positive_id($value) {

    $id = filter_var($value, FILTER_VALIDATE_INT);

    if (!$id || $id < 1) {

        throw new RuntimeException('Invalid item.');
    }

    return $id;
}

// Execute a SELECT query and retrieve multiple records.
function rows($sql, $params = []) {

    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Execute a SELECT query and retrieve one record.
function one($sql, $params = []) {

    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// Execute a database operation.
function run_sql($sql, $params = []) {

    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    return $stmt;
}

// Throw an exception when a condition is not satisfied.
function must($condition, $message) {

    if (!$condition) {

        throw new RuntimeException($message);
    }
}

// Validate a date and time.
function valid_datetime($value) {

    $date = DateTime::createFromFormat('!Y-m-d\TH:i', $value);

    must(
        $date && $date->format('Y-m-d\TH:i') === $value,
        'Invalid date and time.'
    );

    return $date->format('Y-m-d H:i:s');
}

// Validate a date.
function valid_date($value) {

    $date = DateTime::createFromFormat('!Y-m-d', $value);

    must(
        $date && $date->format('Y-m-d') === $value,
        'Invalid date.'
    );

    return $value;
}

// Validate and save an uploaded document.
function save_document($field, $directory, $types, $max_size = 5242880) {

    if (!isset($_FILES[$field]) ||
        $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {

        return null;
    }

    $file = $_FILES[$field];

    // Validate upload status and file size.
    must(
        $file['error'] === UPLOAD_ERR_OK &&
        $file['size'] <= $max_size &&
        is_uploaded_file($file['tmp_name']),
        'Invalid upload or file too large (max 5 MB).'
    );

    // Retrieve the actual file type and extension.
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);

    $ext = strtolower(
        pathinfo($file['name'], PATHINFO_EXTENSION)
    );

    must(
        isset($types[$ext]) &&
        in_array($mime, $types[$ext], true),
        'File format not supported.'
    );

    // Validate PPTX files identified as ZIP archives.
    if ($ext === 'pptx' && $mime === 'application/zip') {

        must(
            class_exists('ZipArchive'),
            'Enable the PHP zip extension for PPTX uploads.'
        );

        $zip = new ZipArchive();

        must(
            $zip->open($file['tmp_name']) === true,
            'Invalid presentation.'
        );

        $ok = $zip->locateName('ppt/presentation.xml') !== false;

        $zip->close();

        must($ok, 'Invalid presentation.');
    }

    // Create the upload directory if necessary.
    must(
        is_dir($directory) || mkdir($directory, 0755, true),
        'Could not create upload directory.'
    );

    // Generate a unique filename.
    $filename = bin2hex(random_bytes(16)) . '.' . $ext;

    // Move the file to its permanent location.
    must(
        move_uploaded_file(
            $file['tmp_name'],
            $directory . '/' . $filename
        ),
        'Could not save file.'
    );

    return $filename;
}