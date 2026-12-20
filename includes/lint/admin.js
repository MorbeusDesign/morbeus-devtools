/**
 * Lint tab of the DevTools page.
 *
 * Runs the linter through the REST API and draws the result. Plain
 * JavaScript with core's wp.apiFetch (which sends the REST nonce) and
 * wp.i18n: no build step. Every value from the server, including file
 * names and messages that come from theme files, is inserted as text,
 * never as HTML.
 *
 * @param {Object} wp   WordPress globals.
 * @param {Object} data Data printed by PHP: { cached: result or null }.
 */
( function ( wp, data ) {
	'use strict';

	const root = document.getElementById( 'morbeus-devtools-lint' );
	if ( ! root || ! wp || ! wp.apiFetch || ! wp.i18n ) {
		return;
	}

	const { __, sprintf } = wp.i18n;
	const button = root.querySelector( '.morbeus-devtools-lint__run' );
	const status = root.querySelector( '.morbeus-devtools-panel__status' );
	const output = root.querySelector( '.morbeus-devtools-lint__results' );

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
	 * Label of a finding level.
	 *
	 * @param {string} level "error" or "warning".
	 * @return {string} Translated label.
	 */
	function levelLabel( level ) {
		return 'error' === level
			? __( 'Error', 'morbeus-devtools' )
			: __( 'Warning', 'morbeus-devtools' );
	}

	/**
	 * One summary tile.
	 *
	 * @param {string} value    Value.
	 * @param {string} label    Label.
	 * @param {string} modifier Status class suffix.
	 * @return {HTMLElement} Tile.
	 */
	function tile( value, label, modifier ) {
		const node = el( 'div', 'morbeus-devtools-tile is-' + modifier );
		// Label first for screen readers; CSS shows the value on top.
		node.appendChild( el( 'dt', 'morbeus-devtools-tile__label', label ) );
		node.appendChild( el( 'dd', 'morbeus-devtools-tile__value', value ) );
		return node;
	}

	/**
	 * Text that sums up a result, for the status line.
	 *
	 * @param {Object} res Result.
	 * @return {string} Summary.
	 */
	function summaryText( res ) {
		return sprintf(
			/* translators: 1: number of errors, 2: number of warnings, 3: number of files. */
			__(
				'%1$d error(s), %2$d warning(s), %3$d file(s) checked.',
				'morbeus-devtools'
			),
			res.errors,
			res.warnings,
			res.files_checked
		);
	}

	/**
	 * Filter buttons: all, errors, warnings.
	 *
	 * @param {Object} res Result.
	 * @return {HTMLElement} Button group.
	 */
	function filters( res ) {
		const group = el( 'div', 'morbeus-devtools-filters' );
		group.setAttribute( 'role', 'group' );
		group.setAttribute(
			'aria-label',
			__( 'Show findings', 'morbeus-devtools' )
		);

		const options = [
			[
				'all',
				sprintf(
					/* translators: %d: number of findings. */ __(
						'All (%d)',
						'morbeus-devtools'
					),
					res.errors + res.warnings
				),
			],
			[
				'error',
				sprintf(
					/* translators: %d: number of errors. */ __(
						'Errors (%d)',
						'morbeus-devtools'
					),
					res.errors
				),
			],
			[
				'warning',
				sprintf(
					/* translators: %d: number of warnings. */ __(
						'Warnings (%d)',
						'morbeus-devtools'
					),
					res.warnings
				),
			],
		];

		options.forEach( function ( option ) {
			const item = el( 'button', 'button', option[ 1 ] );
			item.type = 'button';
			item.setAttribute(
				'aria-pressed',
				filter === option[ 0 ] ? 'true' : 'false'
			);
			item.addEventListener( 'click', function () {
				filter = option[ 0 ];
				render();
				const pressed = output.querySelector(
					'.morbeus-devtools-filters [aria-pressed="true"]'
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
	 * Table of findings for the current filter.
	 *
	 * @param {Object[]} findings Findings.
	 * @return {HTMLElement} Table.
	 */
	function table( findings ) {
		const node = el(
			'table',
			'widefat striped morbeus-devtools-lint__table'
		);
		const head = el( 'thead' );
		const row = el( 'tr' );
		[
			__( 'Level', 'morbeus-devtools' ),
			__( 'Rule', 'morbeus-devtools' ),
			__( 'File', 'morbeus-devtools' ),
			__( 'Message', 'morbeus-devtools' ),
		].forEach( function ( label ) {
			const th = el( 'th', '', label );
			th.scope = 'col';
			row.appendChild( th );
		} );
		head.appendChild( row );
		node.appendChild( head );

		const body = el( 'tbody' );
		findings.forEach( function ( finding ) {
			const tr = el( 'tr' );

			const level = el( 'td' );
			const light = el(
				'span',
				'morbeus-devtools-light is-' +
					( 'error' === finding.level ? 'critical' : 'warning' ),
				levelLabel( finding.level )
			);
			level.appendChild( light );
			tr.appendChild( level );

			const rule = el( 'td' );
			rule.appendChild( el( 'code', '', finding.rule ) );
			tr.appendChild( rule );

			const file = el( 'td' );
			file.appendChild(
				el(
					'code',
					'',
					finding.line > 0
						? finding.file + ':' + finding.line
						: finding.file
				)
			);
			tr.appendChild( file );

			tr.appendChild( el( 'td', '', finding.message ) );
			body.appendChild( tr );
		} );
		node.appendChild( body );

		return node;
	}

	/**
	 * Draws the current result.
	 *
	 * @return {void}
	 */
	function render() {
		output.textContent = '';

		if ( ! result ) {
			output.appendChild(
				el(
					'p',
					'morbeus-devtools-empty',
					__(
						'The theme has not been analysed yet.',
						'morbeus-devtools'
					)
				)
			);
			return;
		}

		const summary = el( 'dl', 'morbeus-devtools-summary' );
		summary.appendChild(
			tile(
				result.errors,
				1 === result.errors
					? __( 'error', 'morbeus-devtools' )
					: __( 'errors', 'morbeus-devtools' ),
				result.errors ? 'critical' : 'good'
			)
		);
		summary.appendChild(
			tile(
				result.warnings,
				1 === result.warnings
					? __( 'warning', 'morbeus-devtools' )
					: __( 'warnings', 'morbeus-devtools' ),
				result.warnings ? 'warning' : 'good'
			)
		);
		summary.appendChild(
			tile(
				result.files_checked,
				1 === result.files_checked
					? __( 'file checked', 'morbeus-devtools' )
					: __( 'files checked', 'morbeus-devtools' ),
				'info'
			)
		);
		output.appendChild( summary );

		output.appendChild(
			el(
				'p',
				'morbeus-devtools-meta',
				sprintf(
					/* translators: 1: theme name, 2: time since the analysis, for example "5 mins ago". */
					__( '%1$s, analysed %2$s.', 'morbeus-devtools' ),
					result.theme_name || result.theme,
					result.age
				)
			)
		);

		( result.skipped || [] ).forEach( function ( file ) {
			output.appendChild(
				el(
					'p',
					'morbeus-devtools-notice is-warning',
					sprintf(
						/* translators: %s: file path relative to the themes directory. */
						__(
							'%s was skipped or only partly scanned: it is unreadable, larger than 1 MB or too complex to parse.',
							'morbeus-devtools'
						),
						file
					)
				)
			);
		} );

		if ( ! result.findings.length ) {
			output.appendChild(
				el(
					'p',
					'morbeus-devtools-notice is-good',
					__( 'No problems found.', 'morbeus-devtools' )
				)
			);
			return;
		}

		output.appendChild( filters( result ) );

		const shown = result.findings.filter( function ( finding ) {
			return 'all' === filter || finding.level === filter;
		} );
		if ( shown.length ) {
			output.appendChild( table( shown ) );
		} else {
			output.appendChild(
				el(
					'p',
					'morbeus-devtools-empty',
					__(
						'Nothing to show with this filter.',
						'morbeus-devtools'
					)
				)
			);
		}

		if ( result.truncated ) {
			output.appendChild(
				el(
					'p',
					'morbeus-devtools-notice is-info',
					sprintf(
						/* translators: %d: number of findings shown. */
						__(
							'Only the first %d findings are listed. Run wp devtools lint for the full list.',
							'morbeus-devtools'
						),
						result.findings.length
					)
				)
			);
		}
	}

	button.addEventListener( 'click', function () {
		button.disabled = true;
		root.setAttribute( 'aria-busy', 'true' );
		status.textContent = __( 'Analysing the theme…', 'morbeus-devtools' );

		wp.apiFetch( { path: '/morbeus-devtools/v1/lint', method: 'POST' } )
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
								'The analysis failed. Try again, or run wp devtools lint.',
								'morbeus-devtools'
							);
			} )
			.finally( function () {
				button.disabled = false;
				root.removeAttribute( 'aria-busy' );
			} );
	} );

	render();
} )( window.wp, window.morbeusDevtoolsLint );
