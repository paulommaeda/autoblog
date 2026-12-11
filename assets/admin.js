/* global jQuery, AutoBlogAdmin */
( function ( $ ) {
	'use strict';

	// Show the AI options only when a mode is selected.
	function toggleAi() {
		var mode = $( '#ab-ai-mode' ).val();
		$( '.autoblog-ai-option' ).toggle( !! mode );
		$( '.autoblog-ai-language' ).toggle( mode === 'translate' || mode === 'rewrite_translate' );
	}
	$( document ).on( 'change', '#ab-ai-mode', toggleAi );
	$( toggleAi );

	// Confirm deletion.
	$( document ).on( 'click', '.autoblog-delete', function ( e ) {
		if ( ! window.confirm( AutoBlogAdmin.i18n.confirm ) ) {
			e.preventDefault();
		}
	} );

	// Feedback for slow actions.
	$( document ).on( 'click', '.autoblog-run, .autoblog-ai-test', function () {
		$( this ).text( AutoBlogAdmin.i18n.loading ).css( 'pointer-events', 'none' );
	} );

	// List the models available to an API key.
	$( document ).on( 'click', '.autoblog-load-models', function () {
		var $btn = $( this );
		var provider = $btn.data( 'provider' );
		var $row = $btn.closest( 'td' );
		var $status = $row.find( '.autoblog-models-status' );
		var $list = $( '#ab-models-' + provider );

		$btn.prop( 'disabled', true );
		$status.removeClass( 'is-error is-ok' ).text( AutoBlogAdmin.i18n.loading );

		$.post( AutoBlogAdmin.ajaxUrl, {
			action: 'autoblog_models',
			provider: provider,
			_ajax_nonce: AutoBlogAdmin.nonce
		} ).done( function ( res ) {
			if ( res && res.success ) {
				$list.empty();
				$.each( res.data, function ( i, id ) {
					$list.append( $( '<option>' ).attr( 'value', id ) );
				} );
				$status.addClass( 'is-ok' ).text( AutoBlogAdmin.i18n.found.replace( '%d', res.data.length ) );
			} else {
				$status.addClass( 'is-error' ).text( res && res.data ? res.data : 'Error' );
			}
		} ).fail( function ( xhr ) {
			$status.addClass( 'is-error' ).text( 'HTTP ' + xhr.status );
		} ).always( function () {
			$btn.prop( 'disabled', false );
		} );
	} );

	// Find out how the posts of a URL will be read.
	$( document ).on( 'click', '.autoblog-detect', function () {
		var $btn = $( this );
		var $out = $( '.autoblog-detect-result' );
		var url = $.trim( $( '#ab-url' ).val() );
		if ( ! url ) {
			$( '#ab-url' ).trigger( 'focus' );
			return;
		}
		$btn.prop( 'disabled', true );
		$out.html( $( '<p class="description">' ).text( AutoBlogAdmin.i18n.detecting ) );

		$.post( AutoBlogAdmin.ajaxUrl, {
			action: 'autoblog_detect',
			url: url,
			type: $( '#ab-source-type' ).val(),
			noverify: $( 'input[name="abtble[forcessl]"]' ).is( ':checked' ) ? '' : '1',
			_ajax_nonce: AutoBlogAdmin.detect
		} ).done( function ( res ) {
			$out.empty();
			if ( res && res.success ) {
				var $list = $( '<ul class="autoblog-detect-items">' );
				$.each( res.data.items, function ( i, title ) {
					$list.append( $( '<li>' ).text( title ) );
				} );
				$out.append( $( '<p class="autoblog-detect-ok">' ).text( res.data.message ) ).append( $list );
				if ( res.data.title && ! $.trim( $( '#ab-title' ).val() ) ) {
					$( '#ab-title' ).val( res.data.title );
				}
			} else {
				$out.append( $( '<p class="autoblog-detect-error">' ).text( res && res.data ? res.data : 'Error' ) );
			}
		} ).fail( function ( xhr ) {
			$out.html( $( '<p class="autoblog-detect-error">' ).text( 'HTTP ' + xhr.status ) );
		} ).always( function () {
			$btn.prop( 'disabled', false );
		} );
	} );

	// Feed form: social options only when enabled.
	function toggleSocial() {
		$( '.autoblog-social-option' ).toggle( $( '#ab-social' ).is( ':checked' ) );
	}
	$( document ).on( 'change', '#ab-social', toggleSocial );
	$( toggleSocial );

	// Settings: find the Pages and Instagram accounts of a Meta token.
	function usePage( page ) {
		if ( page.token ) {
			$( '#ab-meta-token' ).val( page.token );
		}
		$( '#ab-fb-page-id' ).val( page.id );
		$( '#ab-fb-page-name' ).val( page.name );
		$( '#ab-ig-user-id' ).val( page.ig_id );
		$( '#ab-ig-username' ).val( page.ig_username );
	}
	function pageLabel( page ) {
		return page.name + ' — ' + ( page.ig_username ? 'Instagram @' + page.ig_username : AutoBlogAdmin.i18n.noIg );
	}
	$( document ).on( 'click', '.autoblog-meta-connect', function () {
		var $btn = $( this );
		var $out = $( '.autoblog-meta-result' );
		$btn.prop( 'disabled', true );
		$out.html( $( '<p class="description">' ).text( AutoBlogAdmin.i18n.loading ) );
		$.post( AutoBlogAdmin.ajaxUrl, {
			action: 'autoblog_meta_connect',
			token: $.trim( $( '#ab-meta-token' ).val() || '' ),
			_ajax_nonce: AutoBlogAdmin.meta
		} ).done( function ( res ) {
			$out.empty();
			if ( ! res || ! res.success ) {
				$out.append( $( '<p class="autoblog-detect-error">' ).text( res && res.data ? res.data : 'Error' ) );
				return;
			}
			var pages = res.data;
			if ( pages.length === 1 ) {
				usePage( pages[ 0 ] );
				$out.append( $( '<p class="autoblog-detect-ok">' ).text( pageLabel( pages[ 0 ] ) + '. ' + AutoBlogAdmin.i18n.connected ) );
				return;
			}
			var $select = $( '<select>' );
			$.each( pages, function ( i, page ) {
				$select.append( $( '<option>' ).val( i ).text( pageLabel( page ) ) );
			} );
			$select.on( 'change', function () {
				usePage( pages[ $( this ).val() ] );
			} );
			usePage( pages[ 0 ] );
			$out.append( $( '<p>' ).text( AutoBlogAdmin.i18n.pickPage ).append( ' ' ).append( $select ) )
				.append( $( '<p class="autoblog-detect-ok">' ).text( AutoBlogAdmin.i18n.connected ) );
		} ).fail( function ( xhr ) {
			$out.html( $( '<p class="autoblog-detect-error">' ).text( 'HTTP ' + xhr.status ) );
		} ).always( function () {
			$btn.prop( 'disabled', false );
		} );
	} );

	// Post editor box: copy a caption.
	$( document ).on( 'click', '.autoblog-social-copy', function () {
		var $btn = $( this );
		var text = $btn.closest( '.autoblog-social-col' ).find( 'textarea' ).val();
		var done = function () {
			var label = $btn.text();
			$btn.text( AutoBlogAdmin.i18n.copied );
			setTimeout( function () { $btn.text( label ); }, 1500 );
		};
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( text ).then( done );
		} else {
			var $tmp = $( '<textarea>' ).val( text ).appendTo( 'body' ).trigger( 'select' );
			document.execCommand( 'copy' );
			$tmp.remove();
			done();
		}
	} );

	// Post editor box: publish now, with the caption as it is in the box.
	$( document ).on( 'click', '.autoblog-social-publish', function () {
		var $btn = $( this );
		if ( $btn.data( 'confirm' ) && ! window.confirm( $btn.data( 'confirm' ) ) ) {
			return;
		}
		var $form = $( '<form method="post">' ).attr( 'action', AutoBlogAdmin.postUrl );
		var fields = {
			action: 'autoblog_social_publish',
			post: $btn.data( 'post' ),
			network: $btn.data( 'network' ),
			_wpnonce: $btn.data( 'nonce' ),
			caption: $btn.closest( '.autoblog-social-col' ).find( 'textarea' ).val()
		};
		$.each( fields, function ( name, value ) {
			$( '<input type="hidden">' ).attr( 'name', name ).val( value ).appendTo( $form );
		} );
		$btn.prop( 'disabled', true ).text( AutoBlogAdmin.i18n.publishing );
		$form.appendTo( 'body' ).trigger( 'submit' );
	} );
}( jQuery ) );
