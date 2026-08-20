<?php
require_once "../../config.php";
include "../tool-config_dist.php";
require_once("../dao/D2LGrades.php");

use \Tsugi\Core\LTIX;
use \Grades\D2L\Grades;

// Retrieve the launch data if present
$LAUNCH = LTIX::requireData();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    $result = ['success' => 0, 'msg' => 'invalid request method'];
    echo json_encode($result);
    exit;
}

$site_id = $LAUNCH->ltiRawParameter('context_id', 'none');
$path = isset($_GET['path']) ? trim(strtolower($_GET['path']), '/') : '';

if ($path === '') {
    echo json_encode(['success' => 0, 'msg' => 'missing path parameter']);
    exit;
}

$grades = new Grades($tool, $site_id);

switch ($path) {
    case 'health':
        $result = $grades->getHealthStatus();
        break;

    case 'grades':
        $result = $grades->getGrades();
        break;

    case 'grades/setup':
        $result = $grades->getGradesSetup();
        break;

    case 'grades/categories':
        $result = $grades->getGradesCategories();
        break;

    default:
        if (preg_match('/^grades\/([^\/]+)\/values$/', $path, $matches)) {
            $result = $grades->getGradeValues($matches[1]);
        } else if (preg_match('/^grades\/([^\/]+)\/exemptions$/', $path, $matches)) {
            $result = $grades->getGradeExemptions($matches[1]);
        } else {
            $result = ['success' => 0, 'msg' => 'unsupported path'];
        }
}

header('Content-Type: application/json');
echo json_encode($result);
exit;