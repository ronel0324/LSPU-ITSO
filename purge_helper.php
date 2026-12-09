<?php
// admin_includes/purge_helper.php

function deleteIpFiles(array $row, string $uploadDir): void {
    $cols = ['endorsement_letter', 'application_form', 'application_fee',
             'issued_certificate', 'project_file', 'highlighted_pdf'];

    $base = realpath($uploadDir);
    if (!$base) return;

    foreach ($cols as $col) {
        $f = $row[$col] ?? '';
        if (!$f || $f === '0' || $f === 'X') continue;

        // Siguraduhing nasa loob ng uploads folder ang buburahin
        $full = realpath($base . DIRECTORY_SEPARATOR . $f);
        if ($full && strpos($full, $base . DIRECTORY_SEPARATOR) === 0 && is_file($full)) {
            @unlink($full);
        }
    }
}

function purgeExpiredTrash(mysqli $conn, string $uploadDir = __DIR__ . '/../uploads/'): int {
    // Parehong rule sa days_left ng display query (days_left <= 0 = expired)
    $sel = $conn->prepare(
        "SELECT ip_id, endorsement_letter, application_form, application_fee,
                issued_certificate, project_file, highlighted_pdf
         FROM intellectual_properties
         WHERE deleted_at IS NOT NULL
           AND DATEDIFF(DATE_ADD(deleted_at, INTERVAL 30 DAY), CURDATE()) <= 0"
    );
    $sel->execute();
    $res = $sel->get_result();

    $ids = [];
    while ($row = $res->fetch_assoc()) {
        $ids[] = (int)$row['ip_id'];
        deleteIpFiles($row, $uploadDir);
    }
    $sel->close();

    if (empty($ids)) return 0;

    $ph  = implode(',', array_fill(0, count($ids), '?'));
    $del = $conn->prepare("DELETE FROM intellectual_properties WHERE ip_id IN ($ph)");
    $del->bind_param(str_repeat('i', count($ids)), ...$ids);
    $del->execute();
    $count = $del->affected_rows;
    $del->close();

    return $count;
}