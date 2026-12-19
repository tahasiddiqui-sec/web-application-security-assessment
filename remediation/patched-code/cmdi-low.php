<?php

if( isset( $_POST[ 'Submit' ]  ) ) {
	// Get input
	$target = trim( $_REQUEST[ 'ip' ] );

	// Accept only a valid IPv4 address; reject everything else
	if( filter_var( $target, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) === false ) {
		$cmd = 'Invalid input: please enter a valid IPv4 address.';
	}
	else {
		// Determine OS and execute the ping command with the argument shell-escaped
		if( stristr( php_uname( 's' ), 'Windows NT' ) ) {
			$cmd = shell_exec( 'ping  ' . escapeshellarg( $target ) );
		}
		else {
			$cmd = shell_exec( 'ping  -c 4 ' . escapeshellarg( $target ) );
		}
	}

	// Feedback for the end user
	$html .= "<pre>{$cmd}</pre>";
}

?>
