<?php
require_once "../config.php";
include 'tool-config_dist.php';
include 'src/Template.php';

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
// stop PHP from automatically embedding PHPSESSID on local URLs
ini_set('session.use_trans_sid', false);
error_reporting(E_ALL);

use \Tsugi\Util\U;
use \Tsugi\Util\Net;
use \Tsugi\Core\LTIX;
use \Tsugi\Core\Settings;
use \Tsugi\UI\SettingsForm;
use \Tsugi\Blob\BlobUtil;

// Retrieve the launch data if present
$LAUNCH = LTIX::requireData();
$p = $CFG->dbprefix;

$upload_max_size_bytes = BlobUtil::maxUploadBytes();
$upload_max_size = U::displaySize($upload_max_size_bytes);

$menu = false; // We are not using a menu

// $postdata = LTIX::ltiRawPostArray();

$EID = $LAUNCH->ltiRawParameter('ext_d2l_username', $LAUNCH->ltiRawParameter('lis_person_sourcedid', $USER->id));
$context = [
    'instructor' => $USER->instructor,
    'EID'        => $EID,
    'context_id' => $CONTEXT->id,
    'styles'     => [ addSession('static/css/d2l.min.css'), addSession('static/css/app.min.css') ],
    'component_scripts' => [ ],
    'scripts'    => [ addSession('static/js/size.controller.min.js') ],
    'process_url' => addSession( str_replace("\\","/",$CFG->getCurrentFileUrl('actions/process.php')) )
];

if (!$USER->instructor) {
    header('Location: ' . addSession('student.php'));
}

// Start of the output
$OUTPUT->header();

Template::view('templates/header.html', $context);

$OUTPUT->bodyStart();
$OUTPUT->topNav($menu);

if ($tool['debug']) {
    echo '<pre>'; print_r($context); echo '</pre>';
}

Template::view('templates/instructor-body.html', $context);

$OUTPUT->footerStart();

Template::view('templates/instructor-footer.html', $context);

$OUTPUT->footerEnd();
?>