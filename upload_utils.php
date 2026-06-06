<?php

function saveLeaveDocumentUpload($file, &$error = '') {
    if (!isset($file) || !is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        $error = 'Document upload failed. Please try again.';
        return false;
    }

    $maxSize = 5 * 1024 * 1024;
    if (($file['size'] ?? 0) > $maxSize) {
        $error = 'Document file size must not exceed 5 MB.';
        return false;
    }

    $originalName = $file['name'] ?? '';
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $allowedExtensions = ['pdf', 'jpg', 'jpeg', 'png'];
    if (!in_array($extension, $allowedExtensions, true)) {
        $error = 'Only PDF, JPG, JPEG, and PNG documents are allowed.';
        return false;
    }

    $allowedMimeTypes = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($file['tmp_name']);
    if (!in_array($mimeType, $allowedMimeTypes[$extension], true)) {
        $error = 'Uploaded document type does not match the file extension.';
        return false;
    }

    $targetDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads';
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true)) {
        $error = 'Unable to prepare upload folder.';
        return false;
    }

    $safeName = bin2hex(random_bytes(16)) . '.' . $extension;
    $targetPath = $targetDir . DIRECTORY_SEPARATOR . $safeName;
    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        $error = 'Unable to save uploaded document.';
        return false;
    }

    return 'uploads/' . $safeName;
}
