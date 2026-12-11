/**
 * axell/regulation: the regulation document. Its inner blocks are core
 * groups (cover, chapters, clauses, terms, callout, colophon), headings,
 * paragraphs and lists, plus axell/page-break and axell/regulation-contents;
 * the page and the PDF are rendered from them on the server
 * (Regulation_Markup). The toolbar switches the canvas between the cover
 * and the content; the panel holds the fields the text refers to as
 * {name} placeholders.
 */
import { registerBlockType, registerBlockVariation } from '@wordpress/blocks';
import {
	BlockControls,
	InnerBlocks,
	InspectorControls,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';
import {
	PanelBody,
	TextControl,
	ToolbarButton,
	ToolbarGroup,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _x } from '@wordpress/i18n';
import metadata from './block.json';
import './editor.scss';

type Attributes = Record< string, string | undefined >;

type Field = {
	attribute: string;
	label: string;
	type?: 'date' | 'text';
};

const fields = (): Field[] => [
	{
		attribute: 'company',
		label: _x( 'Company', 'regulation field', 'axellcore-atelier' ),
	},
	{
		attribute: 'document',
		label: _x( 'Document', 'regulation field', 'axellcore-atelier' ),
	},
	{
		attribute: 'edition',
		label: _x( 'Edition', 'regulation field', 'axellcore-atelier' ),
	},
	{
		attribute: 'year',
		label: _x( 'Year', 'regulation field', 'axellcore-atelier' ),
	},
	{
		attribute: 'date',
		label: _x( 'Date', 'regulation field', 'axellcore-atelier' ),
		type: 'date',
	},
	{
		attribute: 'version',
		label: _x( 'Version', 'regulation field', 'axellcore-atelier' ),
	},
	{
		attribute: 'city',
		label: _x( 'City', 'regulation field', 'axellcore-atelier' ),
	},
	{
		attribute: 'address',
		label: _x( 'Address', 'regulation field', 'axellcore-atelier' ),
	},
	{
		attribute: 'state',
		label: _x( 'State', 'regulation field', 'axellcore-atelier' ),
	},
	{
		attribute: 'postal',
		label: _x( 'Postal code', 'regulation field', 'axellcore-atelier' ),
	},
];

/** The labels of the CSS counters, as on the page (Regulation_Markup). */
const labelStyle = (): Record< string, string > => {
	const css = ( value: string ) =>
		'"' + value.replace( /\\/g, '\\\\' ).replace( /"/g, '\\"' ) + '"';
	return {
		'--label-chapter': css(
			// The space is part of the label (CSS content, as the PHP label).
			// eslint-disable-next-line @wordpress/i18n-no-flanking-whitespace
			_x( 'Chapter ', 'regulation label', 'axellcore-atelier' )
		),
		'--label-clause': css(
			// The space is part of the label (CSS content, as the PHP label).
			// eslint-disable-next-line @wordpress/i18n-no-flanking-whitespace
			_x( 'Clause ', 'regulation label', 'axellcore-atelier' )
		),
		'--label-clause-sep': css(
			// The space is part of the label (CSS content, as the PHP label).
			// eslint-disable-next-line @wordpress/i18n-no-flanking-whitespace
			_x( ' — ', 'regulation label', 'axellcore-atelier' )
		),
		'--label-terms': css(
			_x( 'Terms', 'regulation contents label', 'axellcore-atelier' )
		),
	};
};

function Edit( {
	attributes,
	setAttributes,
}: {
	attributes: Attributes;
	setAttributes: ( next: Attributes ) => void;
} ) {
	const [ view, setView ] = useState< 'content' | 'cover' >( 'content' );
	const blockProps = useBlockProps( {
		// The cover view shows the PDF's cover (regulation.css, with the
		// block's gradient and white text); the content view, the web's
		// reading column (linear.css).
		className: `doc hicontrast is-view-${ view }${
			'cover' === view ? '' : ' linear'
		}`,
		style: labelStyle(),
	} );
	const innerBlocksProps = useInnerBlocksProps(
		{ className: 'regulation' },
		{ templateLock: false }
	);

	return (
		<>
			<BlockControls>
				<ToolbarGroup>
					<ToolbarButton
						isPressed={ 'cover' === view }
						onClick={ () => setView( 'cover' ) }
					>
						{ _x(
							'Cover',
							'regulation view',
							'axellcore-atelier'
						) }
					</ToolbarButton>
					<ToolbarButton
						isPressed={ 'content' === view }
						onClick={ () => setView( 'content' ) }
					>
						{ _x(
							'Content',
							'regulation view',
							'axellcore-atelier'
						) }
					</ToolbarButton>
				</ToolbarGroup>
			</BlockControls>
			<InspectorControls>
				<PanelBody
					title={ __( 'Fields', 'axellcore-atelier' ) }
					initialOpen
				>
					<p>
						{ __(
							'Shown wherever the text uses them.',
							'axellcore-atelier'
						) }
					</p>
					{ fields().map( ( field ) => (
						<TextControl
							key={ field.attribute }
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							type={ field.type ?? 'text' }
							label={ field.label }
							value={ attributes[ field.attribute ] ?? '' }
							onChange={ ( value: string ) =>
								setAttributes( { [ field.attribute ]: value } )
							}
						/>
					) ) }
				</PanelBody>
			</InspectorControls>
			<div { ...blockProps }>
				<div { ...innerBlocksProps } />
			</div>
		</>
	);
}

registerBlockType( metadata.name, {
	...metadata,
	edit: Edit,
	save: () => <InnerBlocks.Content />,
} as unknown as Parameters< typeof registerBlockType >[ 1 ] );

/*
 * The regulation's sections, as core/group variations: a tag and a class,
 * nothing else (the stylesheets of the page do the rest).
 */
const sections: Array< {
	name: string;
	title: string;
	tagName: string;
	className: string;
} > = [
	{
		name: 'regulation-cover',
		title: _x( 'Regulation cover', 'block variation', 'axellcore-atelier' ),
		tagName: 'header',
		className: 'cover',
	},
	{
		name: 'regulation-chapter',
		title: _x(
			'Regulation chapter',
			'block variation',
			'axellcore-atelier'
		),
		tagName: 'section',
		className: 'chapter',
	},
	{
		name: 'regulation-clause',
		title: _x(
			'Regulation clause',
			'block variation',
			'axellcore-atelier'
		),
		tagName: 'section',
		className: 'clause',
	},
	{
		name: 'regulation-terms',
		title: _x( 'Regulation terms', 'block variation', 'axellcore-atelier' ),
		tagName: 'section',
		className: 'terms',
	},
	{
		name: 'regulation-colophon',
		title: _x(
			'Regulation colophon',
			'block variation',
			'axellcore-atelier'
		),
		tagName: 'footer',
		className: 'colophon',
	},
];

sections.forEach( ( section ) => {
	registerBlockVariation( 'core/group', {
		name: section.name,
		title: section.title,
		scope: [ 'inserter', 'transform' ],
		attributes: {
			tagName: section.tagName,
			className: section.className,
		},
		isActive: ( attrs: Record< string, unknown > ) =>
			typeof attrs.className === 'string' &&
			attrs.className.split( ' ' ).includes( section.className ),
	} );
} );
