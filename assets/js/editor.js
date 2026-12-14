/* MG Multilang: "Language" panel in the block editor. Data goes through the
 * mg-multilang/v1 REST routes; wp.apiFetch sends the X-WP-Nonce header. */
( function ( wp, config ) {
	if ( ! wp || ! config ) {
		return;
	}
	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var __ = wp.i18n.__;
	var c = wp.components;
	var useSelect = wp.data.useSelect;
	var Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
	var ns = '/' + config.namespace;

	function notice( type, message ) {
		wp.data.dispatch( 'core/notices' ).createNotice( type, message, { type: 'snackbar', isDismissible: true } );
	}

	function errorMessage( err ) {
		return ( err && err.message ) || __( 'Something went wrong.', 'mg-multilang' );
	}

	function statusLabel( status ) {
		var map = {
			publish: __( 'Published', 'mg-multilang' ),
			draft: __( 'Draft', 'mg-multilang' ),
			pending: __( 'Pending', 'mg-multilang' ),
			future: __( 'Scheduled', 'mg-multilang' ),
			private: __( 'Private', 'mg-multilang' ),
			'auto-draft': __( 'Draft', 'mg-multilang' ),
		};
		return map[ status ] || status;
	}

	function LinkExisting( props ) {
		var state = useState( '' );
		var search = state[ 0 ];
		var setSearch = state[ 1 ];
		var listState = useState( null );
		var list = listState[ 0 ];
		var setList = listState[ 1 ];

		function find() {
			wp.apiFetch( {
				path: wp.url.addQueryArgs( ns + '/posts/' + props.postId + '/candidates', { lang: props.lang, search: search } ),
			} ).then( setList, function ( err ) {
				notice( 'error', errorMessage( err ) );
			} );
		}

		return el(
			'div',
			{ className: 'mg-multilang-link-existing' },
			el( c.TextControl, {
				label: __( 'Find an existing post', 'mg-multilang' ),
				value: search,
				onChange: setSearch,
				__nextHasNoMarginBottom: true,
			} ),
			el( c.Button, { variant: 'secondary', size: 'small', onClick: find }, __( 'Search', 'mg-multilang' ) ),
			list && ! list.length ? el( 'p', null, __( 'Nothing found.', 'mg-multilang' ) ) : null,
			list
				? el(
						'ul',
						null,
						list.map( function ( item ) {
							return el(
								'li',
								{ key: item.id },
								el(
									c.Button,
									{
										variant: 'link',
										onClick: function () {
											props.onLink( item.id );
										},
									},
									( item.title || '#' + item.id ) + ' (' + statusLabel( item.status ) + ')'
								)
							);
						} )
				  )
				: null
		);
	}

	function LanguagePanel() {
		var data = useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			return {
				postId: editor.getCurrentPostId(),
				status: editor.getEditedPostAttribute( 'status' ),
			};
		}, [] );
		var postId = data.postId;
		var infoState = useState( null );
		var info = infoState[ 0 ];
		var setInfo = infoState[ 1 ];
		var busyState = useState( false );
		var busy = busyState[ 0 ];
		var setBusy = busyState[ 1 ];
		var linkState = useState( '' );
		var linking = linkState[ 0 ];
		var setLinking = linkState[ 1 ];

		function load() {
			return wp.apiFetch( { path: ns + '/posts/' + postId + '/translations' } ).then( setInfo, function ( err ) {
				notice( 'error', errorMessage( err ) );
			} );
		}

		function call( path, method, body ) {
			setBusy( true );
			return wp
				.apiFetch( { path: ns + path, method: method, data: body } )
				.finally( function () {
					setBusy( false );
				} );
		}

		useEffect(
			function () {
				// A new translation is linked by TranslationStarter, which then reloads the page.
				if ( postId && ! ( config.from && config.fromLang && data.status === 'auto-draft' ) ) {
					load();
				}
			},
			[ postId ]
		);

		if ( ! info ) {
			return el( c.Spinner );
		}

		var own = info.lang;
		var translations = info.translations || {};
		var unsaved = data.status === 'auto-draft';

		function setLanguage( code ) {
			call( '/posts/' + postId + '/language', 'POST', { lang: code } ).then( setInfo, function ( err ) {
				notice( 'error', errorMessage( err ) );
			} );
		}

		function create( code, mode ) {
			call( '/posts/' + postId + '/translations', 'POST', { lang: code, mode: mode } ).then(
				function ( res ) {
					notice( 'success', mode === 'deepl' ? __( 'Machine translation saved as a draft.', 'mg-multilang' ) : __( 'Translation draft created.', 'mg-multilang' ) );
					load();
					if ( res && res.edit_link ) {
						window.open( res.edit_link, '_blank', 'noopener' );
					}
				},
				function ( err ) {
					notice( 'error', errorMessage( err ) );
				}
			);
		}

		function machineTranslate( code ) {
			call( '/posts/' + postId + '/machine-translate', 'POST', { lang: code } ).then(
				function ( res ) {
					notice(
						'success',
						res.mode === 'revision'
							? __( 'The translation is published, so the machine translation was saved as a revision. Review it under Revisions.', 'mg-multilang' )
							: __( 'Machine translation saved.', 'mg-multilang' )
					);
					load();
				},
				function ( err ) {
					notice( 'error', errorMessage( err ) );
				}
			);
		}

		function unlink( id ) {
			call( '/posts/' + id + '/link', 'DELETE' ).then( load, function ( err ) {
				notice( 'error', errorMessage( err ) );
			} );
		}

		function linkTo( code, id ) {
			call( '/posts/' + postId + '/link', 'POST', { target: id } ).then(
				function ( res ) {
					setInfo( res );
					setLinking( '' );
				},
				function ( err ) {
					notice( 'error', errorMessage( err ) );
				}
			);
		}

		function toggleSync( enabled ) {
			call( '/posts/' + postId + '/sync', 'POST', { enabled: enabled } ).then( setInfo, function ( err ) {
				notice( 'error', errorMessage( err ) );
			} );
		}

		var options = config.languages.map( function ( l ) {
			return { label: ( l.flag ? l.flag + ' ' : '' ) + l.name, value: l.code };
		} );

		var rows = config.languages
			.filter( function ( l ) {
				return l.code !== own;
			} )
			.map( function ( l ) {
				var t = translations[ l.code ];
				var body;
				if ( t && t.readable ) {
					body = el(
						'div',
						null,
						t.edit_link ? el( c.ExternalLink, { href: t.edit_link }, t.title || __( '(no title)', 'mg-multilang' ) ) : el( 'span', null, t.title ),
						el( 'span', { className: 'mg-multilang-status' }, ' — ' + statusLabel( t.status ) ),
						el(
							'div',
							{ className: 'mg-multilang-row-actions' },
							config.deepl && t.edit_link
								? el( c.Button, { variant: 'link', disabled: busy || unsaved, onClick: function () { machineTranslate( l.code ); } }, __( 'Translate with DeepL', 'mg-multilang' ) )
								: null,
							t.edit_link ? el( c.Button, { variant: 'link', isDestructive: true, disabled: busy, onClick: function () { unlink( t.id ); } }, __( 'Unlink', 'mg-multilang' ) ) : null
						)
					);
				} else if ( t ) {
					body = el( 'span', null, __( 'A translation exists that you cannot open.', 'mg-multilang' ) );
				} else {
					body = el(
						'div',
						{ className: 'mg-multilang-row-actions' },
						el( c.Button, { variant: 'secondary', size: 'small', disabled: busy || unsaved, href: wp.url.addQueryArgs( config.newUrl, { mlang_from: postId, mlang_lang: l.code } ) }, __( 'Add', 'mg-multilang' ) ),
						el( c.Button, { variant: 'secondary', size: 'small', disabled: busy || unsaved, onClick: function () { create( l.code, 'duplicate' ); } }, __( 'Duplicate', 'mg-multilang' ) ),
						config.deepl ? el( c.Button, { variant: 'secondary', size: 'small', disabled: busy || unsaved, onClick: function () { create( l.code, 'deepl' ); } }, 'DeepL' ) : null,
						el( c.Button, { variant: 'link', disabled: busy || unsaved, onClick: function () { setLinking( linking === l.code ? '' : l.code ); } }, __( 'Link existing', 'mg-multilang' ) ),
						linking === l.code ? el( LinkExisting, { postId: postId, lang: l.code, onLink: function ( id ) { linkTo( l.code, id ); } } ) : null
					);
				}
				return el( 'li', { key: l.code, className: 'mg-multilang-row' }, el( 'strong', null, ( l.flag ? l.flag + ' ' : '' ) + l.name ), body );
			} );

		var self = translations[ own ];
		return el(
			wp.element.Fragment,
			null,
			el( c.SelectControl, {
				label: __( 'Language', 'mg-multilang' ),
				value: own || '',
				options: options,
				disabled: busy,
				onChange: setLanguage,
				__nextHasNoMarginBottom: true,
			} ),
			unsaved ? el( 'p', { className: 'description' }, __( 'Save the post once to add translations.', 'mg-multilang' ) ) : null,
			el( 'h3', { className: 'mg-multilang-heading' }, __( 'Translations', 'mg-multilang' ) ),
			el( 'ul', { className: 'mg-multilang-rows' }, rows ),
			el( c.ToggleControl, {
				label: __( 'Keep content in sync', 'mg-multilang' ),
				help: __( 'Title, content and excerpt are copied between the translations that have this option on.', 'mg-multilang' ),
				checked: !! ( self && self.sync ),
				disabled: busy || unsaved,
				onChange: toggleSync,
				__nextHasNoMarginBottom: true,
			} ),
			busy ? el( c.Spinner ) : null
		);
	}

	// Opened from "Add translation" (post-new.php?mlang_from=…&mlang_lang=…): link this new
	// draft to its source with a nonce-checked REST call, then reload it with the copied
	// terms and fields. Rendered outside the panel so it runs even when the sidebar is closed.
	function TranslationStarter() {
		var data = useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			return { postId: editor.getCurrentPostId(), status: editor.getEditedPostAttribute( 'status' ) };
		}, [] );
		var started = wp.element.useRef( false );
		useEffect(
			function () {
				if ( started.current || ! data.postId || ! config.from || ! config.fromLang || data.status !== 'auto-draft' ) {
					return;
				}
				started.current = true;
				wp.apiFetch( {
					path: ns + '/posts/' + data.postId + '/translation-of',
					method: 'POST',
					data: { source: config.from, lang: config.fromLang },
				} ).then(
					function () {
						window.location.replace( wp.url.addQueryArgs( 'post.php', { post: data.postId, action: 'edit' } ) );
					},
					function ( err ) {
						notice( 'error', errorMessage( err ) );
					}
				);
			},
			[ data.postId, data.status ]
		);
		return null;
	}

	wp.plugins.registerPlugin( 'mg-multilang', {
		render: function () {
			return el(
				wp.element.Fragment,
				null,
				el( TranslationStarter ),
				el( Panel, { name: 'mg-multilang-panel', title: __( 'Language', 'mg-multilang' ), className: 'mg-multilang-panel' }, el( LanguagePanel ) )
			);
		},
		icon: 'translation',
	} );

} )( window.wp, window.mgMultilangEditor );
