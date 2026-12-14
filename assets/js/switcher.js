/* MG Multilang: remember the language a visitor picks in the switcher. */
( function () {
	document.addEventListener( 'click', function ( event ) {
		var link = event.target && event.target.closest ? event.target.closest( 'a[data-mg-lang]' ) : null;
		if ( ! link ) {
			return;
		}
		var code = String( link.getAttribute( 'data-mg-lang' ) || '' );
		if ( ! /^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/.test( code ) ) {
			return;
		}
		document.cookie = 'mlang=' + code + ';path=/;max-age=31536000;SameSite=Lax' + ( location.protocol === 'https:' ? ';Secure' : '' );
	} );
} )();
