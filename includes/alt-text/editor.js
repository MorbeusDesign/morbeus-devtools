/**
 * Morbeus DevTools: Alt-text guard for the block editor.
 *
 * Plain script, no build step: it uses only the wp.* globals that WordPress
 * loads as dependencies. It warns, it never blocks saving or publishing.
 *
 * - A dismissible editor notice when the post has images without alt text.
 * - A pre-publish panel that lists them and selects each one on click.
 * - The featured image: its alt text is stored on the attachment, so an
 *   image without one is listed too, with a link to edit it.
 * - A "Decorative image" toggle on Image, Cover and Media & Text blocks,
 *   which keeps the alt empty on purpose (valid under WCAG for images that
 *   carry no information). Where a block has core's own isDecorative
 *   attribute (Image block, WordPress 7.1+), core's "Mark as decorative"
 *   option is used instead and no second toggle is added.
 *
 * The rules match Alt_Text_Scanner (PHP), used by `wp devtools alt-text report`.
 * @param {Object} wp WordPress script globals.
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.data || ! wp.element || ! wp.hooks ) {
		return;
	}

	const el = wp.element.createElement;
	const { Fragment, useCallback, useEffect, useMemo, useState } = wp.element;
	const { __, _n, sprintf } = wp.i18n;
	const { addFilter } = wp.hooks;
	const { createHigherOrderComponent } = wp.compose;
	const { InspectorControls } = wp.blockEditor;
	const { PanelBody, ToggleControl, Notice, Button, ExternalLink } =
		wp.components;
	const { useSelect, useDispatch } = wp.data;
	const { getBlockType } = wp.blocks;

	// WordPress 6.6 moved the slot to wp.editor; 6.5 only has wp.editPost.
	const PrePublishPanel =
		( wp.editor && wp.editor.PluginPrePublishPanel ) ||
		( wp.editPost && wp.editPost.PluginPrePublishPanel );

	const ATTRIBUTE = 'morbeusDevtoolsDecorative';
	const CORE_ATTRIBUTE = 'isDecorative';
	const BLOCKS = [ 'core/image', 'core/cover', 'core/media-text' ];
	const NOTICE_ID = 'morbeus-devtools-alt-text';
	const MAX_DEPTH = 50;
	const config = window.morbeusDevtoolsAltText || {};
	const INSPECTOR_GROUP =
		'content' === config.inspectorGroup ? 'content' : 'default';

	function isBlank( value ) {
		return 'string' !== typeof value || '' === value.trim();
	}

	function altKey( name ) {
		return 'core/media-text' === name ? 'mediaAlt' : 'alt';
	}

	/**
	 * Whether the block shows an image that alt text applies to.
	 *
	 * @param {string} name       Block name.
	 * @param {Object} attributes Block attributes.
	 * @return {boolean} True for an image that is printed as an <img> element.
	 */
	function hasImage( name, attributes ) {
		const a = attributes || {};
		if ( 'core/image' === name ) {
			return ! isBlank( a.url );
		}
		if ( 'core/cover' === name ) {
			// Fixed and repeated backgrounds are CSS backgrounds: no alt is printed.
			return (
				! isBlank( a.url ) &&
				'image' === ( a.backgroundType || 'image' ) &&
				! a.useFeaturedImage &&
				! a.hasParallax &&
				! a.isRepeated
			);
		}
		if ( 'core/media-text' === name ) {
			return (
				! isBlank( a.mediaUrl ) &&
				'image' === a.mediaType &&
				! a.useFeaturedImage
			);
		}
		return false;
	}

	function isDecorative( attributes ) {
		const a = attributes || {};
		return true === a[ ATTRIBUTE ] || true === a[ CORE_ATTRIBUTE ];
	}

	function needsAlt( name, attributes ) {
		const a = attributes || {};
		return (
			hasImage( name, a ) &&
			! isDecorative( a ) &&
			isBlank( a[ altKey( name ) ] )
		);
	}

	// Whether core registers its own decorative option for the block.
	function hasCoreToggle( name ) {
		const type = getBlockType( name );
		return !! (
			type &&
			type.attributes &&
			type.attributes[ CORE_ATTRIBUTE ]
		);
	}

	/**
	 * Lists the blocks that need alt text, depth first, in document order.
	 * Synced patterns (core/block) live in their own post and are skipped.
	 *
	 * @param {Object[]} blocks Block tree.
	 * @param {Object[]} found  Accumulator.
	 * @param {number}   depth  Current depth.
	 * @return {Object[]} The blocks that need alt text.
	 */
	function collect( blocks, found, depth ) {
		if ( ! Array.isArray( blocks ) || depth > MAX_DEPTH ) {
			return found;
		}
		blocks.forEach( ( block ) => {
			if ( ! block ) {
				return;
			}
			if ( needsAlt( block.name, block.attributes ) ) {
				found.push( block );
			}
			if ( 'core/block' !== block.name ) {
				collect( block.innerBlocks, found, depth + 1 );
			}
		} );
		return found;
	}

	function findMissing( blocks ) {
		return collect( blocks, [], 0 );
	}

	function blockTitle( name ) {
		const type = getBlockType( name );
		return type && type.title ? type.title : name;
	}

	// File name of the image, to tell list entries apart.
	function fileName( block ) {
		const a = block.attributes || {};
		const url = 'core/media-text' === block.name ? a.mediaUrl : a.url;
		const name =
			wp.url && wp.url.getFilename && 'string' === typeof url
				? wp.url.getFilename( url )
				: '';
		return name && name.length > 40
			? name.slice( 0, 39 ) + '\u2026'
			: name || '';
	}

	// 1. The decorative flag: a boolean attribute stored in the block comment.
	// It is registered even where core has isDecorative, so that a flag saved
	// on an older WordPress is kept when the post is edited after an update.
	addFilter(
		'blocks.registerBlockType',
		'morbeus-devtools/alt-text/attribute',
		( settings, name ) => {
			if ( ! BLOCKS.includes( name ) || ! settings.attributes ) {
				return settings;
			}
			return {
				...settings,
				attributes: {
					...settings.attributes,
					[ ATTRIBUTE ]: { type: 'boolean' },
				},
			};
		}
	);

	// 2. The toggle in the block sidebar, shown only when there is an image.
	const withDecorativeToggle = createHigherOrderComponent(
		( BlockEdit ) =>
			function MorbeusDevtoolsAltTextEdit( props ) {
				const { name, attributes, setAttributes, isSelected } = props;
				const supported = BLOCKS.includes( name );
				const key = altKey( name );
				const flagged = supported && true === attributes[ ATTRIBUTE ];
				const blank = supported && isBlank( attributes[ key ] );

				// Once the author types an alt text, the image is no longer
				// decorative: drop the flag so that clearing the alt later
				// warns again instead of passing silently. Only for the
				// selected block, so opening a post never changes it.
				useEffect( () => {
					if ( isSelected && flagged && ! blank ) {
						setAttributes( { [ ATTRIBUTE ]: undefined } );
					}
				}, [ isSelected, flagged, blank, setAttributes ] );

				if (
					! supported ||
					! isSelected ||
					! hasImage( name, attributes )
				) {
					return el( BlockEdit, props );
				}

				const warning =
					blank &&
					! isDecorative( attributes ) &&
					el(
						'div',
						{ style: { marginBottom: '16px' } },
						el(
							Notice,
							{ status: 'warning', isDismissible: false },
							__(
								'This image has no alternative text. Describe it in the Alternative text field, or mark it as decorative.',
								'morbeus-devtools'
							)
						)
					);

				let controls = null;
				if ( hasCoreToggle( name ) ) {
					// Core has its own option: offer to move an old flag to it.
					if (
						flagged &&
						blank &&
						true !== attributes[ CORE_ATTRIBUTE ]
					) {
						controls = el(
							Fragment,
							null,
							el(
								'p',
								null,
								__(
									'Marked as decorative with Morbeus DevTools. WordPress now has its own "Mark as decorative" option for this block.',
									'morbeus-devtools'
								)
							),
							el(
								Button,
								{
									variant: 'secondary',
									onClick: () =>
										setAttributes( {
											[ CORE_ATTRIBUTE ]: true,
											[ ATTRIBUTE ]: undefined,
											[ key ]: '',
										} ),
								},
								__(
									'Use the WordPress option',
									'morbeus-devtools'
								)
							)
						);
					}
				} else {
					let help = __(
						'Turn on only if the image adds no information, such as a pure ornament. The alternative text stays empty on purpose and screen readers skip the image.',
						'morbeus-devtools'
					);
					if ( ! blank ) {
						help = __(
							'This image has alternative text. To mark it as decorative, delete the alternative text first.',
							'morbeus-devtools'
						);
					}
					controls = el( ToggleControl, {
						__nextHasNoMarginBottom: true,
						label: __( 'Decorative image', 'morbeus-devtools' ),
						help,
						checked: flagged && blank,
						disabled: ! blank,
						onChange: ( value ) => {
							setAttributes(
								value
									? { [ ATTRIBUTE ]: true, [ key ]: '' }
									: { [ ATTRIBUTE ]: undefined }
							);
						},
					} );
				}

				if ( ! warning && ! controls ) {
					return el( BlockEdit, props );
				}

				return el(
					Fragment,
					null,
					el( BlockEdit, props ),
					el(
						InspectorControls,
						{ group: INSPECTOR_GROUP },
						el(
							PanelBody,
							{
								title: __(
									'Alternative text check',
									'morbeus-devtools'
								),
								initialOpen: true,
							},
							warning,
							controls
						)
					)
				);
			},
		'withMorbeusDevtoolsDecorativeToggle'
	);

	addFilter(
		'editor.BlockEdit',
		'morbeus-devtools/alt-text/toggle',
		withDecorativeToggle
	);

	// 3. Editor notice and pre-publish panel, both fed by the post's blocks.
	function useMissingImages() {
		const blocks = useSelect(
			( select ) => select( 'core/editor' ).getEditorBlocks(),
			[]
		);
		return useMemo( () => findMissing( blocks ), [ blocks ] );
	}

	const EMPTY_FEATURED = { id: 0, file: '' };

	/**
	 * The featured image when it is an image without alt text.
	 *
	 * The featured image block prints the attachment's own alt text, so the
	 * check reads the attachment through the REST API. The alt text is edited
	 * in the media modal or the Media Library, outside the editor's data
	 * store, so it is read again when the author comes back to the tab and
	 * each time the pre-publish panel opens.
	 *
	 * @return {Object} id (0 when there is nothing to report), file and refresh().
	 */
	function useMissingFeaturedImage() {
		const featured = useSelect(
			( select ) =>
				select( 'core/editor' ).getEditedPostAttribute(
					'featured_media'
				) || 0,
			[]
		);
		const [ info, setInfo ] = useState( EMPTY_FEATURED );
		const [ tick, setTick ] = useState( 0 );
		const refresh = useCallback( () => setTick( ( t ) => t + 1 ), [] );

		useEffect( () => {
			if ( ! featured ) {
				setInfo( EMPTY_FEATURED );
				return;
			}
			let live = true;
			wp.apiFetch( {
				path: wp.url.addQueryArgs( '/wp/v2/media/' + featured, {
					context: 'view',
					_fields: 'id,alt_text,media_type,source_url',
				} ),
			} )
				.then( ( item ) => {
					if ( ! live ) {
						return;
					}
					const missing =
						item &&
						( ! item.media_type || 'image' === item.media_type ) &&
						isBlank( item.alt_text );
					setInfo(
						missing
							? {
									id: featured,
									file:
										wp.url.getFilename(
											item.source_url || ''
										) || '',
								}
							: EMPTY_FEATURED
					);
				} )
				.catch( () => {
					// Deleted or unreadable attachment: nothing to report.
					if ( live ) {
						setInfo( EMPTY_FEATURED );
					}
				} );
			return () => {
				live = false;
			};
		}, [ featured, tick ] );

		useEffect( () => {
			window.addEventListener( 'focus', refresh );
			return () => window.removeEventListener( 'focus', refresh );
		}, [ refresh ] );

		return { id: info.id, file: info.file, refresh };
	}

	function summary( count ) {
		return sprintf(
			/* translators: %d: number of images. */
			_n(
				'%d image has no alternative text.',
				'%d images have no alternative text.',
				count,
				'morbeus-devtools'
			),
			count
		);
	}

	// Reads the featured image again each time the pre-publish panel opens.
	function RefreshOnOpen( { refresh } ) {
		useEffect( () => {
			refresh();
		}, [ refresh ] );
		return null;
	}

	function featuredLabel( file ) {
		// Not a ternary: make-pot drops translator comments inside one.
		if ( ! file ) {
			return __( 'Featured image', 'morbeus-devtools' );
		}
		return sprintf(
			/* translators: %s: image file name. */
			__( 'Featured image (%s)', 'morbeus-devtools' ),
			file
		);
	}

	function AltTextGuard() {
		const missing = useMissingImages();
		const featuredImage = useMissingFeaturedImage();
		const count = missing.length + ( featuredImage.id ? 1 : 0 );
		const hasBlocks = missing.length > 0;
		const { createWarningNotice, removeNotice } =
			useDispatch( 'core/notices' );
		const { selectBlock } = useDispatch( 'core/block-editor' );

		// Replaced only when the count changes, so a dismissed notice stays
		// dismissed until an image is added or fixed.
		useEffect( () => {
			if ( ! count ) {
				removeNotice( NOTICE_ID );
				return;
			}
			createWarningNotice(
				sprintf(
					/* translators: %d: number of images. */
					_n(
						'%d image has no alternative text. Describe it or mark it as decorative. You can still save and publish.',
						'%d images have no alternative text. Describe each image or mark it as decorative. You can still save and publish.',
						count,
						'morbeus-devtools'
					),
					count
				),
				{
					id: NOTICE_ID,
					isDismissible: true,
					actions: hasBlocks
						? [
								{
									label: __(
										'Show the first one',
										'morbeus-devtools'
									),
									// Looked up on click, so it is never a stale block.
									onClick: () => {
										const first = findMissing(
											wp.data
												.select( 'core/editor' )
												.getEditorBlocks()
										)[ 0 ];
										if ( first ) {
											selectBlock( first.clientId );
										}
									},
								},
							]
						: [],
				}
			);
		}, [
			count,
			hasBlocks,
			createWarningNotice,
			removeNotice,
			selectBlock,
		] );

		useEffect( () => () => removeNotice( NOTICE_ID ), [ removeNotice ] );

		if ( ! PrePublishPanel ) {
			return null;
		}

		const items = missing.map( ( block, index ) =>
			el(
				'li',
				{ key: block.clientId },
				el(
					Button,
					{
						variant: 'link',
						onClick: () => selectBlock( block.clientId ),
					},
					fileName( block )
						? sprintf(
								/* translators: 1: block title, such as Image, 2: position in the list, 3: image file name. */
								__( '%1$s %2$d (%3$s)', 'morbeus-devtools' ),
								blockTitle( block.name ),
								index + 1,
								fileName( block )
							)
						: sprintf(
								/* translators: 1: block title, such as Image, 2: position in the list. */
								__( '%1$s %2$d', 'morbeus-devtools' ),
								blockTitle( block.name ),
								index + 1
							)
				)
			)
		);

		if ( featuredImage.id ) {
			items.push(
				el(
					'li',
					{ key: 'featured-image' },
					featuredLabel( featuredImage.file ),
					' ',
					el(
						ExternalLink,
						{
							href: wp.url.addQueryArgs( 'post.php', {
								post: featuredImage.id,
								action: 'edit',
							} ),
						},
						__( 'Edit its alternative text', 'morbeus-devtools' )
					)
				)
			);
		}

		return el(
			PrePublishPanel,
			{
				className: 'morbeus-devtools-alt-text-panel',
				title: count
					? summary( count )
					: __( 'Image alternative text', 'morbeus-devtools' ),
				initialOpen: count > 0,
			},
			el( RefreshOnOpen, { refresh: featuredImage.refresh } ),
			count
				? el(
						Fragment,
						null,
						el(
							'p',
							null,
							__(
								'Screen readers cannot describe these images. Add alternative text, or mark an image as decorative if it adds no information. Publishing is not blocked.',
								'morbeus-devtools'
							)
						),
						el( 'ul', null, items )
					)
				: el(
						'p',
						null,
						__(
							'Every image has alternative text or is marked as decorative.',
							'morbeus-devtools'
						)
					)
		);
	}

	wp.plugins.registerPlugin( 'morbeus-devtools-alt-text', {
		render: AltTextGuard,
		icon: null,
	} );
} )( window.wp );
