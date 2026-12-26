<?php
/*
 * Run by AdminSessionTest with "wp eval-file": writes a message for a session while another request closes it,
 * between the check of the session and the write. Arguments: logged-in cookie, user id, token of the session
 * that does "close all the others".
 */

[$cookie, $userId, $keep] = $args;
$userId = (int) $userId;
$_COOKIE[LOGGED_IN_COOKIE] = urldecode($cookie);
wp_set_current_user($userId);

$closed = false;
add_filter('update_user_metadata', static function ($check, $objectId) use ($userId, $keep, &$closed) {
    if (!$closed && (int) $objectId === $userId) {
        $closed = true; // first: destroy_others() writes a user meta too
        WP_Session_Tokens::get_instance($userId)->destroy_others($keep);
    }
    return $check;
}, 10, 2);

LaVolta\Wp\Admin\Flash::error('Scritto da una sessione chiusa');

echo $closed ? "closed while writing\n" : "nothing was written\n";
