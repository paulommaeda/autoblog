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
}( jQuery ) );
