/* MG Multilang: first-visit language detection on the site root (JS mode). */
( function () {
	var c = window.mgMultilangDetect;
	if ( ! c || /(?:^|;\s*)mlang=/.test( document.cookie ) ) {
		return;
	}
	if ( document.referrer && document.referrer.indexOf( location.protocol + '//' + location.host + '/' ) === 0 ) {
		return;
	}
	var prefs = navigator.languages && navigator.languages.length ? navigator.languages : [ navigator.language || '' ];
	var pick = null;
	for ( var i = 0; i < prefs.length && ! pick; i++ ) {
		var tag = String( prefs[ i ] ).toLowerCase().slice( 0, 35 );
		for ( var j = 0; j < c.langs.length && ! pick; j++ ) {
			if ( c.langs[ j ].tags.indexOf( tag ) !== -1 ) {
				pick = c.langs[ j ];
			}
		}
		var primary = tag.split( '-' )[ 0 ];
		for ( var k = 0; k < c.langs.length && ! pick; k++ ) {
			if ( c.langs[ k ].code.split( '-' )[ 0 ] === primary ) {
				pick = c.langs[ k ];
			}
		}
	}
	var code = pick ? pick.code : c['default'];
	document.cookie = c.cookie + '=' + code + ';path=/;max-age=31536000;SameSite=Lax' + ( c.secure ? ';Secure' : '' );
	if ( pick && pick.code !== c['default'] ) {
		location.replace( pick.url );
	}
} )();
