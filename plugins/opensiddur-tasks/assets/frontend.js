/* Open Siddur Project Tasks — sortable/filterable list and form timing. */
( function () {
	'use strict';

	/* Request form: prove JavaScript ran and record how long the form was open. */
	document.querySelectorAll( '[data-ost-form]' ).forEach( function ( form ) {
		var js = form.querySelector( '[name="ost_js"]' );
		var t0 = form.querySelector( '[name="ost_t0"]' );
		var t1 = form.querySelector( '[name="ost_t1"]' );
		js.value = 'ok';
		t0.value = String( Date.now() );
		form.addEventListener( 'submit', function () {
			t1.value = String( Date.now() );
		} );
	} );

	/* Task lists. Each task is a <tbody> holding its row and its description row. */
	document.querySelectorAll( '[data-ost-tasks]' ).forEach( function ( wrap ) {
		var table = wrap.querySelector( 'table' );
		if ( ! table ) {
			return;
		}
		var tasks = function () {
			return Array.prototype.slice.call( table.querySelectorAll( 'tbody.ost-task' ) );
		};
		var search = wrap.querySelector( '[data-ost-search]' );
		var cat = wrap.querySelector( '[data-ost-category]' );
		var lead = wrap.querySelector( '[data-ost-lead]' );
		var status = wrap.querySelector( '[data-ost-status]' );
		var none = wrap.querySelector( '.ost-noresults' );

		function restripe() {
			var n = 0;
			tasks().forEach( function ( tb ) {
				if ( ! tb.hidden ) {
					tb.classList.toggle( 'ost-alt', n % 2 === 1 );
					n++;
				}
			} );
		}

		/* Descriptions start closed; the title opens them. */
		table.querySelectorAll( '.ost-toggle' ).forEach( function ( btn ) {
			var row = document.getElementById( btn.getAttribute( 'aria-controls' ) );
			if ( ! row ) {
				return;
			}
			row.hidden = true;
			btn.setAttribute( 'aria-expanded', 'false' );
			btn.addEventListener( 'click', function () {
				var open = btn.getAttribute( 'aria-expanded' ) !== 'true';
				btn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
				row.hidden = ! open;
			} );
		} );

		function filter() {
			var q = search ? search.value.trim().toLowerCase() : '';
			var c = cat ? cat.value : '';
			var l = lead ? lead.value : '';
			var st = status ? status.value : '';
			var shown = 0;
			tasks().forEach( function ( tb ) {
				var ok = ( ! q || tb.dataset.title.indexOf( q ) !== -1 ) &&
					( ! c || tb.dataset.category === c ) &&
					( ! l || tb.dataset.lead === l ) &&
					( ! st || tb.dataset.status === st );
				tb.hidden = ! ok;
				if ( ok ) {
					shown++;
				}
			} );
			if ( none ) {
				none.hidden = shown > 0;
			}
			restripe();
		}
		[ search, cat, lead, status ].forEach( function ( el ) {
			if ( el ) {
				el.addEventListener( el.type === 'search' ? 'input' : 'change', filter );
			}
		} );

		table.querySelectorAll( 'th button[data-ost-sort]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var th = btn.parentNode;
				var index = Array.prototype.indexOf.call( th.parentNode.children, th );
				var numeric = btn.dataset.ostSort === 'num';
				var dir = th.getAttribute( 'aria-sort' ) === 'ascending' ? -1 : 1;
				table.querySelectorAll( 'th' ).forEach( function ( h ) {
					h.setAttribute( 'aria-sort', 'none' );
				} );
				th.setAttribute( 'aria-sort', dir === 1 ? 'ascending' : 'descending' );
				var key = function ( tb ) {
					var cell = tb.rows[ 0 ].cells[ index ];
					return cell ? ( cell.dataset.sort || '' ) : '';
				};
				tasks().sort( function ( a, b ) {
					if ( numeric ) {
						return ( parseFloat( key( a ) ) - parseFloat( key( b ) ) ) * dir;
					}
					return key( a ).localeCompare( key( b ), undefined, { numeric: true } ) * dir;
				} ).forEach( function ( tb ) {
					table.appendChild( tb );
				} );
				restripe();
			} );
		} );
	} );
}() );
