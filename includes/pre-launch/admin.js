/**
 * Pre-launch check tab of the DevTools page.
 *
 * Runs the checks through the REST API and draws one light per check.
 * Plain JavaScript with core's wp.apiFetch (which sends the REST nonce) and
 * wp.i18n: no build step. Values from the server are inserted as text.
 *
 * @param {Object} wp WordPress globals.
 */
( function ( wp ) {
	'use strict';

	const root = document.getElementById( 'morbeus-devtools-pre-launch' );
	if ( ! root || ! wp || ! wp.apiFetch || ! wp.i18n ) {
		return;
	}

	const { __, _x, sprintf } = wp.i18n;
	const button = root.querySelector( '.morbeus-devtools-pre-launch__run' );
	const status = root.querySelector( '.morbeus-devtools-panel__status' );
	const output = root.querySelector(
		'.morbeus-devtools-pre-launch__results'
	);

	// Worst first, for the summary.
	const ORDER = [ 'critical', 'warning', 'good', 'info' ];

	/**
	 * Creates an element with an optional class and text.
	 *
	 * @param {string} tag       Tag name.
	 * @param {string} className Class names.
	 * @param {string} text      Text content.
	 * @return {HTMLElement} Element.
	 */
	function el( tag, className, text ) {
		const node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( undefined !== text && null !== text ) {
			node.textContent = String( text );
		}
		return node;
	}

	/**
	 * Label of a status, written next to its colour.
	 *
	 * @param {string} state Status.
	 * @return {string} Translated label.
	 */
	function statusLabel( state ) {
		switch ( state ) {
			case 'critical':
				return __( 'Critical', 'morbeus-devtools' );
			case 'warning':
				return __( 'Check', 'morbeus-devtools' );
			case 'good':
				return __( 'OK', 'morbeus-devtools' );
			default:
				return __( 'Info', 'morbeus-devtools' );
		}
	}

	/**
	 * Plural label of a status for the summary tiles.
	 *
	 * @param {string} state Status.
	 * @param {number} count Number of checks.
	 * @return {string} Translated label.
	 */
	function tileLabel( state, count ) {
		switch ( state ) {
			case 'critical':
				return _x(
					'critical',
					'pre-launch summary',
					'morbeus-devtools'
				);
			case 'warning':
				return _x(
					'to check',
					'pre-launch summary',
					'morbeus-devtools'
				);
			case 'good':
				return _x( 'passed', 'pre-launch summary', 'morbeus-devtools' );
			default:
				return 1 === count
					? __( 'note', 'morbeus-devtools' )
					: __( 'notes', 'morbeus-devtools' );
		}
	}

	/**
	 * Draws the result.
	 *
	 * @param {Object} result Response of the REST route.
	 * @return {void}
	 */
	function render( result ) {
		output.textContent = '';

		const summary = el( 'dl', 'morbeus-devtools-summary' );
		ORDER.forEach( function ( state ) {
			const count = result.counts[ state ] || 0;
			const node = el(
				'div',
				'morbeus-devtools-tile is-' +
					( count || 'good' === state ? state : 'none' )
			);
			node.appendChild(
				el(
					'dt',
					'morbeus-devtools-tile__label',
					tileLabel( state, count )
				)
			);
			node.appendChild(
				el( 'dd', 'morbeus-devtools-tile__value', count )
			);
			summary.appendChild( node );
		} );
		output.appendChild( summary );

		const grid = el( 'div', 'morbeus-devtools-checks' );
		result.groups.forEach( function ( group ) {
			const card = el( 'section', 'morbeus-devtools-card' );
			card.appendChild(
				el( 'h2', 'morbeus-devtools-card__title', group.label )
			);

			const list = el( 'ul', 'morbeus-devtools-checks__list' );
			group.checks.forEach( function ( check ) {
				const item = el(
					'li',
					'morbeus-devtools-check is-' + check.status
				);
				item.appendChild(
					el(
						'span',
						'morbeus-devtools-light is-' + check.status,
						statusLabel( check.status )
					)
				);

				const body = el( 'div', 'morbeus-devtools-check__body' );
				body.appendChild(
					el( 'strong', 'morbeus-devtools-check__label', check.label )
				);
				const message = el(
					'p',
					'morbeus-devtools-check__message',
					check.message
				);
				if ( check.link && /^https?:\/\//i.test( check.link ) ) {
					const link = el(
						'a',
						'',
						check.link_label || __( 'More', 'morbeus-devtools' )
					);
					link.href = check.link;
					if ( 0 !== check.link.indexOf( window.location.origin ) ) {
						link.target = '_blank';
						link.rel = 'noopener noreferrer';
						link.appendChild(
							el(
								'span',
								'screen-reader-text',
								' ' +
									__(
										'(opens in a new tab)',
										'morbeus-devtools'
									)
							)
						);
					}
					message.appendChild( document.createTextNode( ' ' ) );
					message.appendChild( link );
				}
				body.appendChild( message );
				item.appendChild( body );
				list.appendChild( item );
			} );

			card.appendChild( list );
			grid.appendChild( card );
		} );
		output.appendChild( grid );
	}

	/**
	 * Text that sums up a result, for the status line.
	 *
	 * @param {Object} result Response of the REST route.
	 * @return {string} Summary.
	 */
	function summaryText( result ) {
		const c = result.counts;
		if ( ! c.critical && ! c.warning ) {
			return sprintf(
				/* translators: %s: time of the check. */
				__( 'Checked at %s: nothing to fix.', 'morbeus-devtools' ),
				result.time
			);
		}
		return sprintf(
			/* translators: 1: time of the check, 2: number of critical checks, 3: number of checks to look at. */
			__(
				'Checked at %1$s: %2$d critical, %3$d to check.',
				'morbeus-devtools'
			),
			result.time,
			c.critical,
			c.warning
		);
	}

	button.addEventListener( 'click', function () {
		button.disabled = true;
		root.setAttribute( 'aria-busy', 'true' );
		status.textContent = __(
			'Running the checks… This can take a few seconds.',
			'morbeus-devtools'
		);

		wp.apiFetch( {
			path: '/morbeus-devtools/v1/pre-launch',
			method: 'POST',
		} )
			.then( function ( result ) {
				render( result );
				status.textContent = summaryText( result );
			} )
			.catch( function ( error ) {
				status.textContent =
					error && error.message
						? error.message
						: __(
								'The checks could not run. Try again.',
								'morbeus-devtools'
							);
			} )
			.finally( function () {
				button.disabled = false;
				root.removeAttribute( 'aria-busy' );
			} );
	} );
} )( window.wp );
