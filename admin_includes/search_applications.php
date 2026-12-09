<?php
include __DIR__ . '/../db_connect.php';

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

$role = $_SESSION['role'] ?? '';
if (!in_array($role, ['Chairperson', 'Director'], true)) {
    header('Content-Type: application/json');
    http_response_code(401);
    echo json_encode([]);
    exit();
}
if ($role === 'Chairperson' && empty($_SESSION['campus_id'])) {
    header('Content-Type: application/json');
    http_response_code(401);
    echo json_encode([]);
    exit();
}

$campusScope = ($role === 'Chairperson') ? " AND ip.campus_id = ? " : "";
$campusScopeType = ($role === 'Chairperson') ? 'i' : '';
$campusScopeParam = ($role === 'Chairperson') ? [$_SESSION['campus_id']] : [];

// ---- Helpers (kopya mula sa table_completed.php) ----
function formatDateOrNA($date) {
    if (empty($date) || $date === '0000-00-00' || $date === '1970-01-01') {
        return "N/A";
    }
    return date('M d, Y', strtotime($date));
}

function getExpirationClass($date) {
    if (empty($date) || $date === '0000-00-00' || $date === '1970-01-01') return 'na';
    $today = new DateTime();
    $expiration = new DateTime($date);
    $diff = $today->diff($expiration)->days;
    $isExpired = $expiration < $today;
    if ($isExpired) return 'expired';
    elseif ($diff <= 30) return 'expiring30';
    elseif ($diff <= 60) return 'expiring60';
    return '';
}

function calculateExpirationDate($classification, $dateSubmitted) {
    if (empty($dateSubmitted) || $dateSubmitted === '0000-00-00') return null;
    $normalized = strtolower(trim($classification));
    $map = [
        'copyright' => 50, 'patent' => 20, 'trademark' => 10,
        'utility model' => 7, 'industrial design' => 5
    ];
    $years = $map[$normalized] ?? 0;
    if ($years > 0) {
        return date('Y-m-d', strtotime("+$years years", strtotime($dateSubmitted)));
    }
    return null;
}

$type = $_GET['type'] ?? 'pending';
$q = trim($_GET['q'] ?? '');
$like = '%' . $q . '%';

$data = [];

if ($type === 'all') {

    // ---- PENDING ----
    $sql = "
      SELECT ip.*, c.campus_name, d.department_name
      FROM intellectual_properties ip
      LEFT JOIN campuses c ON ip.campus_id = c.campus_id
      LEFT JOIN departments d ON ip.department_id = d.department_id
      WHERE ip.status = 'Pending' AND ip.deleted_at IS NULL
        {$campusScope}
        AND (ip.title LIKE ? OR ip.tracking_id LIKE ? OR ip.classification LIKE ?
             OR c.campus_name LIKE ? OR d.department_name LIKE ? OR ip.authors LIKE ?)
    ";
    $stmt = $conn->prepare($sql);
    $types = $campusScopeType . 'ssssss';
    $params = array_merge($campusScopeParam, [$like, $like, $like, $like, $like, $like]);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $r = $stmt->get_result();
    while ($row = $r->fetch_assoc()) {
        $data[] = [
            'tab'              => 'pending',
            'ip_id'            => $row['ip_id'],
            'title'            => $row['title'],
            'authors'          => $row['authors'],
            'tracking_id'      => $row['tracking_id'],
            'classification'   => $row['classification'],
            'status'           => $row['status'],
            'campus_name'      => $row['campus_name'],
            'department_name'  => $row['department_name'],
            'similarity_score' => $row['similarity_score'],
            'readiness_score'  => $row['readiness_score'],
            'remarks'          => $row['remarks'],
            'has_pdf'          => !empty($row['project_file']),
        ];
    }

    // ---- ONGOING ----
    $sql = "
      SELECT ip.*, c.campus_name, d.department_name
      FROM intellectual_properties ip
      LEFT JOIN campuses c ON ip.campus_id = c.campus_id
      LEFT JOIN departments d ON ip.department_id = d.department_id
      WHERE ip.status = 'Ongoing'
        AND ip.tracking_id IS NOT NULL AND ip.tracking_id != ''
        {$campusScope}
        AND (ip.title LIKE ? OR ip.tracking_id LIKE ? OR ip.classification LIKE ?
             OR c.campus_name LIKE ? OR d.department_name LIKE ? OR ip.authors LIKE ?)
    ";
    $stmt = $conn->prepare($sql);
    $types = $campusScopeType . 'ssssss';
    $params = array_merge($campusScopeParam, [$like, $like, $like, $like, $like, $like]);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $r = $stmt->get_result();
    while ($row = $r->fetch_assoc()) {
        $files_html = "";
        $fileFields = [
            'endorsement_letter' => 'Endorsement Letter',
            'application_form'   => 'Application Form',
            'project_file'       => 'Project File',
            'authors_file'       => 'Authors File',
            'application_fee'    => 'Application Fee',
            'issued_certificate' => 'Issued Certificate',
        ];
        foreach ($fileFields as $field => $label) {
            if (!empty($row[$field])) {
                $files_html .= "<p>{$label}: <span class='file-name'>{$row[$field]}</span> "
                    . "<a href='uploads/{$row[$field]}' target='_blank' class='view-btn'>View</a></p>";
            }
        }
        $data[] = [
            'tab'             => 'ongoing',
            'ip_id'           => $row['ip_id'],
            'title'           => $row['title'],
            'tracking_id'     => $row['tracking_id'],
            'classification'  => $row['classification'],
            'status'          => $row['status'],
            'campus_name'     => $row['campus_name'],
            'department_name' => $row['department_name'],
            'authors'         => $row['authors'],
            'email'           => $row['email'],
            'applicant_name'  => $row['applicant_name'],
            'files_html'      => $files_html,
        ];
    }

    // ---- COMPLETED ----
    $sql = "
      SELECT ip.*, c.campus_name, d.department_name
      FROM intellectual_properties ip
      LEFT JOIN campuses c ON ip.campus_id = c.campus_id
      LEFT JOIN departments d ON ip.department_id = d.department_id
      WHERE ip.status = 'Completed'
        {$campusScope}
        AND (ip.title LIKE ? OR ip.tracking_id LIKE ? OR ip.classification LIKE ?
             OR c.campus_name LIKE ? OR d.department_name LIKE ? OR ip.authors LIKE ?)
    ";
    $stmt = $conn->prepare($sql);
    $types = $campusScopeType . 'ssssss';
    $params = array_merge($campusScopeParam, [$like, $like, $like, $like, $like, $like]);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $r = $stmt->get_result();
    while ($row = $r->fetch_assoc()) {
        $expiration = $row['expiration_date'];
        if (empty($expiration) || $expiration === '0000-00-00') {
            $date_ipophil = $row['date_submitted_to_ipophil'];
            if (!empty($date_ipophil) && $date_ipophil !== '0000-00-00') {
                $expiration = calculateExpirationDate($row['classification'], $date_ipophil);
            } else {
                $expiration = null;
            }
        }
        
        // Build files HTML
        $files_html = "";
        $fileFields = [
            'endorsement_letter' => 'Endorsement Letter',
            'application_form'   => 'Application Form',
            'project_file'       => 'Project File',
            'authors_file'       => 'Authors File',
            'application_fee'    => 'Application Fee',
            'issued_certificate' => 'Issued Certificate',
        ];
        foreach ($fileFields as $field => $label) {
            if (!empty($row[$field])) {
                $files_html .= "<p>{$label}: <span class='file-name'>{$row[$field]}</span> "
                    . "<a href='uploads/{$row[$field]}' target='_blank' class='view-btn'>View</a></p>";
            }
        }
        
        $data[] = [
            'tab'                            => 'completed',
            'ip_id'                          => $row['ip_id'],
            'title'                          => $row['title'],
            'authors'                        => $row['authors'],
            'abstract'                       => $row['abstract'],
            'tracking_id'                    => $row['tracking_id'],
            'classification'                 => $row['classification'],
            'status'                         => $row['status'],
            'campus_name'                    => $row['campus_name'],
            'department_name'                => $row['department_name'],
            'date_submitted_to_itso'         => formatDateOrNA($row['date_submitted_to_itso']),
            'date_submitted_to_ipophil'      => formatDateOrNA($row['date_submitted_to_ipophil']),
            'date_submitted_to_ipophil_raw'  => $row['date_submitted_to_ipophil'],
            'expiration_date'                => formatDateOrNA($expiration),
            'expiration_class'               => getExpirationClass($expiration),
            'files_html'                     => $files_html,
        ];
    }

    header('Content-Type: application/json');
    echo json_encode($data);
    exit;

} elseif ($type === 'pending') {

    $sql = "
      SELECT ip.*, c.campus_name, d.department_name
      FROM intellectual_properties ip
      LEFT JOIN campuses c ON ip.campus_id = c.campus_id
      LEFT JOIN departments d ON ip.department_id = d.department_id
      WHERE ip.status = 'Pending' AND ip.deleted_at IS NULL
        {$campusScope}
        AND (ip.title LIKE ? OR ip.tracking_id LIKE ? OR ip.classification LIKE ?
             OR c.campus_name LIKE ? OR d.department_name LIKE ? OR ip.authors LIKE ?)
      ORDER BY ip.created_at ASC, ip.ip_id ASC
    ";
    $stmt = $conn->prepare($sql);
    $types = $campusScopeType . 'ssssss';
    $params = array_merge($campusScopeParam, [$like, $like, $like, $like, $like, $like]);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $data[] = [
            'ip_id'            => $row['ip_id'],
            'title'            => $row['title'],
            'authors'          => $row['authors'],
            'tracking_id'      => $row['tracking_id'],
            'classification'   => $row['classification'],
            'status'           => $row['status'],
            'campus_name'      => $row['campus_name'],
            'department_name'  => $row['department_name'],
            'similarity_score' => $row['similarity_score'],
            'readiness_score'  => $row['readiness_score'],
            'remarks'          => $row['remarks'],
            'has_pdf'          => !empty($row['project_file']),
        ];
    }

} elseif ($type === 'ongoing') {

    $sql = "
      SELECT ip.*, c.campus_name, d.department_name
      FROM intellectual_properties ip
      LEFT JOIN campuses c ON ip.campus_id = c.campus_id
      LEFT JOIN departments d ON ip.department_id = d.department_id
      WHERE ip.status = 'Ongoing'
        AND ip.tracking_id IS NOT NULL AND ip.tracking_id != ''
        {$campusScope}
        AND (ip.title LIKE ? OR ip.tracking_id LIKE ? OR ip.classification LIKE ?
             OR c.campus_name LIKE ? OR d.department_name LIKE ? OR ip.authors LIKE ?)
      ORDER BY ip.updated_at DESC
    ";
    $stmt = $conn->prepare($sql);
    $types = $campusScopeType . 'ssssss';
    $params = array_merge($campusScopeParam, [$like, $like, $like, $like, $like, $like]);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $files_html = "";
        $fileFields = [
            'endorsement_letter' => 'Endorsement Letter',
            'application_form'   => 'Application Form',
            'project_file'       => 'Project File',
            'authors_file'       => 'Authors File',
            'application_fee'    => 'Application Fee',
            'issued_certificate' => 'Issued Certificate',
        ];
        foreach ($fileFields as $field => $label) {
            if (!empty($row[$field])) {
                $files_html .= "<p>{$label}: <span class='file-name'>{$row[$field]}</span> "
                    . "<a href='uploads/{$row[$field]}' target='_blank' class='view-btn'>View</a></p>";
            }
        }

        $data[] = [
            'ip_id'           => $row['ip_id'],
            'title'           => $row['title'],
            'tracking_id'     => $row['tracking_id'],
            'classification'  => $row['classification'],
            'status'          => $row['status'],
            'campus_name'     => $row['campus_name'],
            'department_name' => $row['department_name'],
            'authors'         => $row['authors'],
            'email'           => $row['email'],
            'applicant_name'  => $row['applicant_name'],
            'files_html'      => $files_html,
        ];
    }

} elseif ($type === 'completed') {

    $sql = "
      SELECT ip.*, c.campus_name, d.department_name
      FROM intellectual_properties ip
      LEFT JOIN campuses c ON ip.campus_id = c.campus_id
      LEFT JOIN departments d ON ip.department_id = d.department_id
      WHERE ip.status = 'Completed'
        {$campusScope}
        AND (ip.title LIKE ? OR ip.tracking_id LIKE ? OR ip.classification LIKE ?
             OR c.campus_name LIKE ? OR d.department_name LIKE ? OR ip.authors LIKE ?)
    ";
    $stmt = $conn->prepare($sql);
    $types = $campusScopeType . 'ssssss';
    $params = array_merge($campusScopeParam, [$like, $like, $like, $like, $like, $like]);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $expiration = $row['expiration_date'];
        if (empty($expiration) || $expiration === '0000-00-00') {
            $date_ipophil = $row['date_submitted_to_ipophil'];
            if (!empty($date_ipophil) && $date_ipophil !== '0000-00-00') {
                $expiration = calculateExpirationDate($row['classification'], $date_ipophil);
            } else {
                $expiration = null;
            }
        }
        
        // Build files HTML
        $files_html = "";
        $fileFields = [
            'endorsement_letter' => 'Endorsement Letter',
            'application_form'   => 'Application Form',
            'project_file'       => 'Project File',
            'authors_file'       => 'Authors File',
            'application_fee'    => 'Application Fee',
            'issued_certificate' => 'Issued Certificate',
        ];
        foreach ($fileFields as $field => $label) {
            if (!empty($row[$field])) {
                $files_html .= "<p>{$label}: <span class='file-name'>{$row[$field]}</span> "
                    . "<a href='uploads/{$row[$field]}' target='_blank' class='view-btn'>View</a></p>";
            }
        }

        $data[] = [
            'ip_id'                          => $row['ip_id'],
            'title'                          => $row['title'],
            'authors'                        => $row['authors'],
            'abstract'                       => $row['abstract'],
            'tracking_id'                    => $row['tracking_id'],
            'classification'                 => $row['classification'],
            'status'                         => $row['status'],
            'campus_name'                    => $row['campus_name'],
            'department_name'                => $row['department_name'],
            'date_submitted_to_itso'         => formatDateOrNA($row['date_submitted_to_itso']),
            'date_submitted_to_ipophil'      => formatDateOrNA($row['date_submitted_to_ipophil']),
            'date_submitted_to_ipophil_raw'  => $row['date_submitted_to_ipophil'],
            'expiration_date'                => formatDateOrNA($expiration),
            'expiration_class'               => getExpirationClass($expiration),
            'files_html'                     => $files_html,
        ];
    }
}

header('Content-Type: application/json');
echo json_encode($data);