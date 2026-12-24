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
		const group = el( 'div', 'morbeus-devtools-segmented' );
		group.setAttribute( 'role', 'group' );
		group.setAttribute(
			'aria-label',
			__( 'Show findings', 'morbeus-devtools' )
		);

		const options = [
			[
				'all',
				sprintf(
					/* translators: %d: number of items in the list. */ __(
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
	 * File path without the active theme's folder, which every finding of
	 * that theme starts with. Files of a parent theme keep their folder.
	 *
	 * @param {string} file Path relative to the themes directory.
	 * @return {string} Shorter path.
	 */
	function shortPath( file ) {
		const prefix = result && result.theme ? result.theme + '/' : '';
		return prefix && 0 === file.indexOf( prefix )
			? file.slice( prefix.length )
			: file;
	}

	/**
	 * Table of findings for the current filter.
	 *
	 * @param {Object[]} findings Findings.
	 * @return {HTMLElement} Table.
	 */
	function table( findings ) {
		const node = el( 'table', 'morbeus-devtools-table' );
		const head = el( 'thead' );
		const row = el( 'tr' );
		[
			[ __( 'Level', 'morbeus-devtools' ), 'is-nowrap' ],
			[ __( 'Rule', 'morbeus-devtools' ), 'is-nowrap' ],
			[ __( 'File', 'morbeus-devtools' ), 'is-nowrap' ],
			[ __( 'Message', 'morbeus-devtools' ), 'is-wide' ],
		].forEach( function ( column ) {
			const th = el( 'th', column[ 1 ], column[ 0 ] );
			th.scope = 'col';
			row.appendChild( th );
		} );
		head.appendChild( row );
		node.appendChild( head );

		const body = el( 'tbody' );
		findings.forEach( function ( finding ) {
			const tr = el( 'tr' );

			const level = el( 'td', 'is-nowrap' );
			const light = el(
				'span',
				'morbeus-devtools-status is-' +
					( 'error' === finding.level ? 'critical' : 'warning' ),
				levelLabel( finding.level )
			);
			level.appendChild( light );
			tr.appendChild( level );

			const rule = el( 'td', 'is-nowrap' );
			rule.appendChild( el( 'code', '', finding.rule ) );
			tr.appendChild( rule );

			const file = el( 'td', 'is-nowrap' );
			const path = shortPath( finding.file );
			const code = el(
				'code',
				'',
				finding.line > 0 ? path + ':' + finding.line : path
			);
			if ( path !== finding.file ) {
				code.title = finding.file;
			}
			file.appendChild( code );
			tr.appendChild( file );

			tr.appendChild( el( 'td', 'is-wide', finding.message ) );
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
				emptyState(
					__( 'No analysis yet', 'morbeus-devtools' ),
					__(
						'Click “Analyse theme” to see which presets are unknown, unused or replaced by hard-coded values.',
						'morbeus-devtools'
					)
				)
			);
			return;
		}

		const head = el( 'div', 'morbeus-devtools-results-head' );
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
		head.appendChild( summary );

		head.appendChild(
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
		output.appendChild( head );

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

		if ( result.unverified && result.unverified.length ) {
			output.appendChild(
				el(
					'p',
					'morbeus-devtools-notice is-info',
					sprintf(
						/* translators: %s: comma-separated list of file:line, relative to the themes directory. */
						__(
							'Not verified, because PHP builds the preset name or the block attributes are not valid JSON: %s',
							'morbeus-devtools'
						),
						result.unverified.map( shortPath ).join( ', ' )
					)
				)
			);
		}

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

		const card = el( 'section', 'morbeus-devtools-card is-flush' );
		const bar = el( 'div', 'morbeus-devtools-card__bar' );
		bar.appendChild(
			el(
				'h2',
				'morbeus-devtools-card__title',
				__( 'Findings', 'morbeus-devtools' )
			)
		);
		bar.appendChild( filters( result ) );
		card.appendChild( bar );
		output.appendChild( card );

		const shown = result.findings.filter( function ( finding ) {
			return 'all' === filter || finding.level === filter;
		} );
		if ( shown.length ) {
			const scroller = el( 'div', 'morbeus-devtools-table-scroll' );
			scroller.appendChild( table( shown ) );
			card.appendChild( scroller );
		} else {
			card.appendChild(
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

	/**
	 * Empty state shown before the first analysis.
	 *
	 * @param {string} title Title.
	 * @param {string} text  Explanation.
	 * @return {HTMLElement} Empty state.
	 */
	function emptyState( title, text ) {
		const box = el(
			'div',
			'morbeus-devtools-card morbeus-devtools-empty-card'
		);
		const icon = el( 'span', 'dashicons dashicons-search' );
		icon.setAttribute( 'aria-hidden', 'true' );
		box.appendChild( icon );
		box.appendChild( el( 'h2', '', title ) );
		box.appendChild( el( 'p', '', text ) );
		return box;
	}

	/**
	 * Runs the analysis through the REST API.
	 */
	function run() {
		if ( button.disabled ) {
			return;
		}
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
				// The empty state's button is gone once results are drawn.
				if ( ! root.contains( root.ownerDocument.activeElement ) ) {
					button.focus();
				}
			} );
	}

	button.addEventListener( 'click', run );

	render();
} )( window.wp, window.morbeusDevtoolsLint );
