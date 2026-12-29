/**
 * Spectre Icon block: editor UI. The saved block is drawn by PHP.
 */
( function ( wp ) {
	'use strict';

	const { createElement: el, Fragment, useEffect, useRef, useState } = wp.element;
	const { __, _n, sprintf } = wp.i18n;
	const { AlignmentControl, BlockControls, InspectorControls, useBlockProps } = wp.blockEditor;
	const {
		Button,
		Modal,
		Notice,
		PanelBody,
		Placeholder,
		RangeControl,
		SelectControl,
		Spinner,
		TextControl,
		ToggleControl,
		ToolbarButton,
		ToolbarGroup,
	} = wp.components;

	// Opt in to the current control styles so newer WordPress logs no deprecations.
	const CONTROL = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };
	const PER_PAGE = 60;

	const blockIcon = el(
		'svg',
		{ xmlns: 'http://www.w3.org/2000/svg', viewBox: '0 0 24 24' },
		el( 'path', {
			d: 'M12 3l2.6 5.6 6.1.7-4.5 4.2 1.2 6L12 16.5l-5.4 3 1.2-6L3.3 9.3l6.1-.7z',
			fill: 'none',
			stroke: 'currentColor',
			strokeWidth: 1.5,
			strokeLinejoin: 'round',
		} )
	);

	// One request per icon, however many blocks use it. Failures are not kept.
	const iconCache = {};
	function loadIcon( library, icon ) {
		const key = library + '/' + icon;
		if ( ! iconCache[ key ] ) {
			iconCache[ key ] = wp.apiFetch( { path: '/spectre-icons/v1/icons/' + key } ).then(
				( result ) => result.svg,
				( error ) => {
					delete iconCache[ key ];
					throw error;
				}
			);
		}
		return iconCache[ key ];
	}

	// The API returns SVG that has been through the plugin's PHP sanitizer.
	function Svg( { svg, className, style } ) {
		return el( 'span', {
			className,
			style,
			'aria-hidden': true,
			dangerouslySetInnerHTML: { __html: svg },
		} );
	}

	function IconPicker( { onSelect, onClose } ) {
		const [ search, setSearch ] = useState( '' );
		const [ library, setLibrary ] = useState( '' );
		const [ page, setPage ] = useState( 1 );
		const [ data, setData ] = useState( { icons: [], total: 0, libraries: [] } );
		const [ status, setStatus ] = useState( 'loading' );

		useEffect( () => {
			let stale = false;
			setStatus( 'loading' );

			const timer = setTimeout( () => {
				wp.apiFetch( {
					path: wp.url.addQueryArgs( '/spectre-icons/v1/icons', {
						search,
						library,
						page,
						per_page: PER_PAGE,
					} ),
				} ).then(
					( result ) => {
						if ( stale ) {
							return;
						}
						setData( ( previous ) => ( {
							...result,
							icons: page > 1 ? previous.icons.concat( result.icons ) : result.icons,
						} ) );
						setStatus( 'ready' );
					},
					() => ! stale && setStatus( 'error' )
				);
			}, search && page === 1 ? 250 : 0 );

			return () => {
				stale = true;
				clearTimeout( timer );
			};
		}, [ search, library, page ] );

		const libraryLabel = ( slug ) =>
			( data.libraries.find( ( entry ) => entry.slug === slug ) || { label: slug } ).label;

		let message = '';
		if ( status === 'ready' ) {
			message = data.total
				? sprintf(
						/* translators: %d: number of matching icons. */
						_n( '%d icon', '%d icons', data.total, 'spectre-icons' ),
						data.total
				  )
				: __( 'No icons found.', 'spectre-icons' );
		}

		return el(
			Modal,
			{
				title: __( 'Choose an icon', 'spectre-icons' ),
				onRequestClose: onClose,
				className: 'spectre-icons-picker',
			},
			el(
				'div',
				{ className: 'spectre-icons-picker__filters' },
				el( TextControl, {
					...CONTROL,
					type: 'search',
					label: __( 'Search icons', 'spectre-icons' ),
					value: search,
					onChange: ( value ) => {
						setSearch( value );
						setPage( 1 );
					},
				} ),
				el( SelectControl, {
					...CONTROL,
					label: __( 'Library', 'spectre-icons' ),
					value: library,
					options: [ { value: '', label: __( 'All libraries', 'spectre-icons' ) } ].concat(
						data.libraries.map( ( item ) => ( { value: item.slug, label: item.label } ) )
					),
					onChange: ( value ) => {
						setLibrary( value );
						setPage( 1 );
					},
				} )
			),
			status === 'error' &&
				el(
					Notice,
					{ status: 'error', isDismissible: false },
					__( 'Icons could not be loaded. Close this window and try again.', 'spectre-icons' )
				),
			el( 'p', { className: 'spectre-icons-picker__status', role: 'status' }, message ),
			el(
				'div',
				{ className: 'spectre-icons-picker__grid', 'aria-busy': status === 'loading' },
				data.icons.map( ( item ) =>
					el(
						'button',
						{
							key: item.library + '/' + item.icon,
							type: 'button',
							className: 'spectre-icons-picker__item',
							title: item.icon + ', ' + libraryLabel( item.library ),
							'aria-label': item.icon + ', ' + libraryLabel( item.library ),
							onClick: () => onSelect( item ),
						},
						el( Svg, { svg: item.svg, className: 'spectre-icons-picker__svg' } ),
						el( 'span', { className: 'spectre-icons-picker__name' }, item.label )
					)
				)
			),
			status === 'loading' && el( Spinner ),
			status === 'ready' &&
				page * PER_PAGE < data.total &&
				el(
					Button,
					{ variant: 'secondary', onClick: () => setPage( page + 1 ) },
					__( 'Load more', 'spectre-icons' )
				)
		);
	}

	function Edit( { attributes, setAttributes } ) {
		const { library, icon, size, label, url, opensInNewTab, textAlign } = attributes;
		const [ isPicking, setPicking ] = useState( false );
		const [ preview, setPreview ] = useState( { key: '', svg: '', failed: false } );
		const picked = useRef( null );
		const key = icon ? library + '/' + icon : '';

		useEffect( () => {
			if ( ! key ) {
				return undefined;
			}
			// The picker already has the SVG for the icon just chosen.
			if ( picked.current && picked.current.key === key ) {
				setPreview( { ...picked.current, failed: false } );
				return undefined;
			}
			let stale = false;
			loadIcon( library, icon ).then(
				( svg ) => ! stale && setPreview( { key, svg, failed: false } ),
				() => ! stale && setPreview( { key, svg: '', failed: true } )
			);
			return () => {
				stale = true;
			};
		}, [ key ] );

		const blockProps = useBlockProps( {
			className: textAlign ? 'has-text-align-' + textAlign : undefined,
		} );

		const picker =
			isPicking &&
			el( IconPicker, {
				onClose: () => setPicking( false ),
				onSelect: ( item ) => {
					picked.current = { key: item.library + '/' + item.icon, svg: item.svg };
					setAttributes( { library: item.library, icon: item.icon } );
					setPicking( false );
				},
			} );

		const isCurrent = preview.key === key;

		if ( ! icon || ( isCurrent && preview.failed ) ) {
			return el(
				'div',
				blockProps,
				el(
					Placeholder,
					{
						icon: blockIcon,
						label: __( 'Spectre Icon', 'spectre-icons' ),
						instructions: icon
							? sprintf(
									/* translators: %s: icon name. */
									__( 'The icon "%s" could not be loaded. Choose another, or reload the editor to try again.', 'spectre-icons' ),
									icon
							  )
							: __( 'Pick an icon to add to your page.', 'spectre-icons' ),
					},
					el(
						Button,
						{ variant: 'primary', onClick: () => setPicking( true ) },
						__( 'Choose icon', 'spectre-icons' )
					)
				),
				picker
			);
		}

		return el(
			Fragment,
			null,
			el(
				BlockControls,
				null,
				el( AlignmentControl, {
					value: textAlign,
					onChange: ( value ) => setAttributes( { textAlign: value } ),
				} ),
				el(
					ToolbarGroup,
					null,
					el( ToolbarButton, { onClick: () => setPicking( true ) }, __( 'Replace icon', 'spectre-icons' ) )
				)
			),
			el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: __( 'Icon settings', 'spectre-icons' ) },
					el( RangeControl, {
						...CONTROL,
						label: __( 'Size in pixels', 'spectre-icons' ),
						value: size,
						min: 8,
						max: 512,
						onChange: ( value ) => setAttributes( { size: value || 48 } ),
					} ),
					el( TextControl, {
						...CONTROL,
						label: __( 'Accessible label', 'spectre-icons' ),
						help: url
							? __( 'Say where the link goes. If empty, the icon name is used.', 'spectre-icons' )
							: __( 'Describe the icon if it carries meaning. Leave empty if it is decoration.', 'spectre-icons' ),
						value: label,
						onChange: ( value ) => setAttributes( { label: value } ),
					} ),
					el( TextControl, {
						...CONTROL,
						type: 'url',
						label: __( 'Link', 'spectre-icons' ),
						value: url,
						onChange: ( value ) => setAttributes( { url: value } ),
					} ),
					url &&
						el( ToggleControl, {
							__nextHasNoMarginBottom: true,
							label: __( 'Open in new tab', 'spectre-icons' ),
							checked: opensInNewTab,
							onChange: ( value ) => setAttributes( { opensInNewTab: value } ),
						} )
				)
			),
			el(
				'div',
				blockProps,
				isCurrent
					? el( Svg, {
							svg: preview.svg,
							className: 'spectre-icons-block-preview',
							style: { width: size + 'px', height: size + 'px' },
					  } )
					: el( Spinner ),
				picker
			)
		);
	}

	wp.blocks.registerBlockType( 'spectre-icons/icon', {
		icon: blockIcon,
		edit: Edit,
		save: () => null,
	} );
} )( window.wp );
