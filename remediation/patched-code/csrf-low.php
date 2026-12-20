<?php

if( $_SERVER[ 'REQUEST_METHOD' ] === 'POST' &&
	array_key_exists( 'user_token', $_POST ) &&
	array_key_exists( 'password_current', $_POST ) &&
	array_key_exists( 'password_new', $_POST ) &&
	array_key_exists( 'password_conf', $_POST ) &&
	array_key_exists( 'Change', $_POST ) ) {

	// Check Anti-CSRF token
	checkToken( $_POST[ 'user_token' ], $_SESSION[ 'session_token' ], 'index.php' );

	// Get input
	$pass_current = $_POST[ 'password_current' ];
	$pass_new     = $_POST[ 'password_new' ];
	$pass_conf    = $_POST[ 'password_conf' ];

	// Verify the current password before allowing a change
	$current_user = dvwaCurrentUser();
	$current_user_safe = mysqli_real_escape_string( $GLOBALS["___mysqli_ston"], $current_user );
	$check = "SELECT password FROM `users` WHERE user = '" . $current_user_safe . "';";
	$check_result = mysqli_query( $GLOBALS["___mysqli_ston"], $check );
	$row = mysqli_fetch_assoc( $check_result );
	$stored_hash = $row[ 'password' ];

	if( md5( $pass_current ) !== $stored_hash ) {
		$html .= "<pre>Current password is incorrect.</pre>";
	}
	else if( $pass_new == $pass_conf ) {
		// They do!
		$pass_new = mysqli_real_escape_string( $GLOBALS["___mysqli_ston"], $pass_new );
		$pass_new = md5( $pass_new );

		// Update the database
		$insert = "UPDATE `users` SET password = '$pass_new' WHERE user = '" . $current_user_safe . "';";
		$result = mysqli_query($GLOBALS["___mysqli_ston"],  $insert ) or die( '<pre>' . ((is_object($GLOBALS["___mysqli_ston"])) ? mysqli_error($GLOBALS["___mysqli_ston"]) : (($___mysqli_res = mysqli_connect_error()) ? $___mysqli_res : false)) . '</pre>' );

		// Feedback for the user
		$html .= "<pre>Password Changed.</pre>";
	}
	else {
		// Issue with passwords matching
		$html .= "<pre>Passwords did not match.</pre>";
	}

	((is_null($___mysqli_res = mysqli_close($GLOBALS["___mysqli_ston"]))) ? false : $___mysqli_res);
}

// Generate Anti-CSRF token
generateSessionToken();

?>
