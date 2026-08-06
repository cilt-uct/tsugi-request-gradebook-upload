<?php
require_once "../config.php";
include 'tool-config_dist.php';

// The Tsugi PHP API Documentation is available at:
// http://do1.dr-chuck.com/tsugi/phpdoc/

use \Tsugi\Util\Net;
use \Tsugi\Util\U;
use \Tsugi\Core\LTIX;
use \Tsugi\Core\Settings;
use \Tsugi\UI\SettingsForm;

$LTI = LTIX::requireData();

// Handle the incoming post first
if ( $LTI->link && $LTI->link->id && SettingsForm::handleSettingsPost() ) {
    header('Location: '.addSession('index.php') ) ;
    return;
}

if ( $USER->instructor ) {
    header( 'Location: '.addSession('instructor.php') ) ;
} else {
    header( 'Location: '.addSession('student.php') ) ;
}
