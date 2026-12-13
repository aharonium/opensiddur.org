/* Open Siddur Project Tasks — admin quick edit and bulk-action safeguards. */
( function () {
	'use strict';

	function toggle( id, open ) {
		var row = document.getElementById( 'task-' + id );
		var quick = document.getElementById( 'ost-quick-' + id );
		if ( ! row || ! quick ) {
			return;
		}
		row.hidden = open;
		quick.hidden = ! open;
		if ( open ) {
			var first = quick.querySelector( 'input[name="title"]' );
			if ( first ) {
				first.focus();
			}
		} else {
			var link = row.querySelector( '.ost-quick-link' );
			if ( link ) {
				link.focus();
			}
		}
	}

	document.addEventListener( 'click', function ( e ) {
		var link = e.target.closest( '.ost-quick-link' );
		if ( link ) {
			e.preventDefault();
			toggle( link.dataset.id, true );
			return;
		}
		var cancel = e.target.closest( '.ost-quick-cancel' );
		if ( cancel ) {
			toggle( cancel.dataset.id, false );
		}
	} );

	document.addEventListener( 'keydown', function ( e ) {
		if ( e.key !== 'Escape' ) {
			return;
		}
		var quick = e.target.closest && e.target.closest( '.ost-quick-row' );
		if ( quick ) {
			toggle( quick.id.replace( 'ost-quick-', '' ), false );
		}
	} );

	/* Confirm bulk changes that could touch many tasks or clear leads. */
	var table = document.querySelector( '.wp-list-table.tasks' );
	var form = table && table.closest( 'form' );
	if ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			var submitter = e.submitter || {};
			if ( submitter.name === 'filter_action' || submitter.id === 'search-submit' ) {
				return;
			}
			var top = form.querySelector( '[name="action"]' );
			var bottom = form.querySelector( '[name="action2"]' );
			var action = ( submitter.id === 'doaction2' && bottom ) ? bottom.value : ( top ? top.value : '-1' );
			if ( action === '-1' ) {
				return;
			}
			var all = form.querySelector( '[name="bulk_all"]' );
			var lead = form.querySelector( '[name="bulk_lead"]' );
			var msg = '';
			if ( action === 'set_lead' && lead && ! lead.value.trim() ) {
				msg = 'The lead box is empty, so this will remove the lead (showing “Help wanted”). Continue?';
			} else if ( all && all.checked ) {
				msg = 'Apply this to every task matching the current view and filters?';
			} else if ( action === 'delete' ) {
				msg = 'Delete the ticked tasks permanently?';
			}
			if ( msg && ! window.confirm( msg ) ) {
				e.preventDefault();
			}
		} );
	}
}() );
