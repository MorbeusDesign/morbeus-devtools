/**
 * Pre-launch check tab of the DevTools page.
 *
 * Runs the checks through the REST API and draws one light per check.
 * Plain JavaScript with core's wp.apiFetch (which sends the REST nonce) and
 * wp.i18n: no build step. Values from the server are inserted as text.
 *
 * @param {Object} wp   WordPress globals.
 * @param {Object} data Data printed by PHP: { cached: last result or null }.
 */
( function ( wp, data ) {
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

	let result = data && data.cached ? data.cached : null;
	let filter = 'all';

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
	 * Whether a check needs action.
	 *
	 * @param {Object} check Check.
	 * @return {boolean} True for critical and warning.
	 */
	function needsAction( check ) {
		return 'critical' === check.status || 'warning' === check.status;
	}

	/**
	 * Filter buttons: all checks, or only those to fix.
	 *
	 * @param {number} total Number of checks.
	 * @param {number} toFix Number of checks to fix.
	 * @return {HTMLElement} Button group.
	 */
	function filters( total, toFix ) {
		const group = el( 'div', 'morbeus-devtools-segmented' );
		group.setAttribute( 'role', 'group' );
		group.setAttribute(
			'aria-label',
			__( 'Show checks', 'morbeus-devtools' )
		);

		[
			[
				'all',
				/* translators: %d: number of items in the list. */
				sprintf( __( 'All (%d)', 'morbeus-devtools' ), total ),
			],
			[
				'fix',
				/* translators: %d: number of checks to fix. */
				sprintf( __( 'To fix (%d)', 'morbeus-devtools' ), toFix ),
			],
		].forEach( function ( option ) {
			const item = el( 'button', '', option[ 1 ] );
			item.type = 'button';
			item.setAttribute(
				'aria-pressed',
				filter === option[ 0 ] ? 'true' : 'false'
			);
			item.addEventListener( 'click', function () {
				filter = option[ 0 ];
				render();
				const pressed = output.querySelector(
					'.morbeus-devtools-segmented [aria-pressed="true"]'
				);
				if ( pressed ) {
					pressed.focus();
				}
			} );
			group.appendChild( item );
		} );

		return group;
	}

	/**
	 * One check row: status, label, message and link.
	 *
	 * @param {Object} check Check.
	 * @return {HTMLElement} List item.
	 */
	function checkRow( check ) {
		const item = el( 'li', 'morbeus-devtools-check is-' + check.status );
		item.appendChild(
			el(
				'span',
				'morbeus-devtools-status is-' + check.status,
				statusLabel( check.status )
			)
		);
		item.appendChild(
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
						' ' + __( '(opens in a new tab)', 'morbeus-devtools' )
					)
				);
			}
			message.appendChild( document.createTextNode( ' ' ) );
			message.appendChild( link );
		}
		item.appendChild( message );
		return item;
	}

	/**
	 * Empty state shown before the first check.
	 *
	 * @return {HTMLElement} Empty state.
	 */
	function emptyState() {
		const box = el(
			'div',
			'morbeus-devtools-card morbeus-devtools-empty-card'
		);
		const icon = el( 'span', 'dashicons dashicons-yes-alt' );
		icon.setAttribute( 'aria-hidden', 'true' );
		box.appendChild( icon );
		box.appendChild(
			el( 'h2', '', __( 'No check yet', 'morbeus-devtools' ) )
		);
		box.appendChild(
			el(
				'p',
				'',
				__(
					'Click “Run checks” to see search engine settings, keys and salts, permissions and PHP limits at a glance.',
					'morbeus-devtools'
				)
			)
		);
		return box;
	}

	/**
	 * Draws the current result.
	 *
	 * @return {void}
	 */
	function render() {
		output.textContent = '';

		if ( ! result ) {
			output.appendChild( emptyState() );
			return;
		}

		const head = el( 'div', 'morbeus-devtools-results-head' );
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
		head.appendChild( summary );
		head.appendChild(
			el(
				'p',
				'morbeus-devtools-meta',
				sprintf(
					/* translators: 1: time of the check, 2: time since the check, for example "5 mins ago". */
					__( 'Checked at %1$s (%2$s).', 'morbeus-devtools' ),
					result.time,
					result.age
				)
			)
		);
		output.appendChild( head );

		let total = 0;
		let toFix = 0;
		result.groups.forEach( function ( group ) {
			total += group.checks.length;
			toFix += group.checks.filter( needsAction ).length;
		} );

		const bar = el( 'div', 'morbeus-devtools-results-bar' );
		bar.appendChild( filters( total, toFix ) );
		output.appendChild( bar );

		const list = el( 'div', 'morbeus-devtools-checks' );
		result.groups.forEach( function ( group ) {
			const checks = group.checks.filter( function ( check ) {
				return 'all' === filter || needsAction( check );
			} );
			if ( ! checks.length ) {
				return;
			}
			const card = el( 'section', 'morbeus-devtools-card is-flush' );
			card.appendChild(
				el( 'h2', 'morbeus-devtools-card__title', group.label )
			);
			const items = el( 'ul', 'morbeus-devtools-checks__list' );
			checks.forEach( function ( check ) {
				items.appendChild( checkRow( check ) );
			} );
			card.appendChild( items );
			list.appendChild( card );
		} );

		if ( ! list.childNodes.length ) {
			list.appendChild(
				el(
					'p',
					'morbeus-devtools-notice is-good',
					__( 'Nothing to fix.', 'morbeus-devtools' )
				)
			);
		}
		output.appendChild( list );
	}

	/**
	 * Text that sums up a result, for the status line.
	 *
	 * @param {Object} res Response of the REST route.
	 * @return {string} Summary.
	 */
	function summaryText( res ) {
		const c = res.counts;
		if ( ! c.critical && ! c.warning ) {
			return __( 'Checks finished: nothing to fix.', 'morbeus-devtools' );
		}
		return sprintf(
			/* translators: 1: number of critical checks, 2: number of checks to look at. */
			__(
				'Checks finished: %1$d critical, %2$d to check.',
				'morbeus-devtools'
			),
			c.critical,
			c.warning
		);
	}

	/**
	 * Runs the checks through the REST API.
	 */
	function run() {
		if ( button.disabled ) {
			return;
		}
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
			.then( function ( response ) {
				result = response;
				filter = 'all';
				render();
				status.textContent = summaryText( response );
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
				if ( ! root.contains( root.ownerDocument.activeElement ) ) {
					button.focus();
				}
			} );
	}

	button.addEventListener( 'click', run );

	render();
} )( window.wp, window.morbeusDevtoolsPreLaunch );
