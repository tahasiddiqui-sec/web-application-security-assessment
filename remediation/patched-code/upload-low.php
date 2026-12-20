<?php

if( isset( $_POST[ 'Upload' ] ) ) {
	// Where are we going to be writing to?
	$target_path  = DVWA_WEB_PAGE_TO_ROOT . "hackable/uploads/";

	$uploaded_name = $_FILES[ 'uploaded' ][ 'name' ];
	$uploaded_tmp  = $_FILES[ 'uploaded' ][ 'tmp_name' ];
	$uploaded_ext  = strtolower( pathinfo( $uploaded_name, PATHINFO_EXTENSION ) );

	$allowed_extensions = array( 'jpg', 'jpeg', 'png', 'gif' );

	// Reject anything that isn't an allowed image extension
	if( !in_array( $uploaded_ext, $allowed_extensions, true ) ) {
		$html .= '<pre>Your image was not uploaded. Allowed file types: jpg, jpeg, png, gif.</pre>';
	}
	// Reject anything that isn't actually a valid image (content check, not just extension)
	else if( getimagesize( $uploaded_tmp ) === false ) {
		$html .= '<pre>Your image was not uploaded. The file content is not a valid image.</pre>';
	}
	else {
		// Generate a random server-side filename; never trust the client-supplied name
		$target_path .= uniqid( '', true ) . '.' . $uploaded_ext;

		// Can we move the file to the upload folder?
		if( !move_uploaded_file( $uploaded_tmp, $target_path ) ) {
			// No
			$html .= '<pre>Your image was not uploaded.</pre>';
		}
		else {
			// Yes!
			$html .= "<pre>{$target_path} succesfully uploaded!</pre>";
		}
	}
}

?>
