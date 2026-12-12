import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
	PanelBody,
	SelectControl,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';
import type { BlockEditProps } from '@wordpress/blocks';
import type { FormControlAttributes, FormControlOption } from './types';
import ControlElement from './control-element';
import { useSelectPreview } from './select-preview';
import './editor.scss';

const MASK_OPTIONS = [
	{ label: __( '— none —', 'axellcore-atelier' ), value: '' },
	{ label: __( 'CPF / CNPJ', 'axellcore-atelier' ), value: 'cpf-cnpj' },
	{ label: __( 'CEP (postal code)', 'axellcore-atelier' ), value: 'cep' },
	{ label: __( 'Phone', 'axellcore-atelier' ), value: 'phone' },
];

function optionsToText( options: FormControlOption[] ): string {
	return ( options || [] )
		.map( ( o ) => `${ o.label || '' }|${ o.value || '' }` )
		.join( '\n' );
}

function textToOptions( text: string ): FormControlOption[] {
	return text
		.split( '\n' )
		.map( ( line ) => line.trim() )
		.filter( Boolean )
		.map( ( line ) => {
			const parts = line.split( '|' );
			return {
				label: ( parts[ 0 ] || '' ).trim(),
				value: ( parts[ 1 ] !== undefined
					? parts[ 1 ]
					: parts[ 0 ] || ''
				).trim(),
			};
		} );
}

export default function Edit( {
	attributes,
	setAttributes,
	clientId,
}: BlockEditProps< FormControlAttributes > ) {
	const blockProps = useBlockProps(
		useSelectPreview( clientId, attributes.type === 'select' )
	);
	const [ editingPlaceholder, setEditingPlaceholder ] = useState( false );

	return (
		<>
			<InspectorControls>
				<PanelBody
					title={ __( 'Control', 'axellcore-atelier' ) }
					initialOpen
				>
					<TextControl
						label={ __( 'ID', 'axellcore-atelier' ) }
						value={ attributes.id }
						help={ __(
							'Matches the paired label block’s "For" field. Also used as the fallback name attribute when Name is left empty.',
							'axellcore-atelier'
						) }
						onChange={ ( value: string ) =>
							setAttributes( { id: value } )
						}
					/>
					<TextControl
						label={ __(
							'Name (name attribute)',
							'axellcore-atelier'
						) }
						value={ attributes.name }
						help={ __(
							'Leave empty to reuse the ID.',
							'axellcore-atelier'
						) }
						onChange={ ( value: string ) =>
							setAttributes( { name: value } )
						}
					/>
					{ attributes.type === 'hidden' && (
						<TextControl
							label={ __( 'Value', 'axellcore-atelier' ) }
							value={ attributes.value }
							onChange={ ( value: string ) =>
								setAttributes( { value } )
							}
						/>
					) }
					{ attributes.type !== 'hidden' &&
						attributes.type !== 'autocomplete' && (
							<SelectControl
								label={ __(
									'Autocomplete (browser)',
									'axellcore-atelier'
								) }
								help={ __(
									'HTML autocomplete attribute: the browser suggests saved data.',
									'axellcore-atelier'
								) }
								value={ attributes.autofill }
								options={
									[
										{
											label: __(
												'— none —',
												'axellcore-atelier'
											),
											value: '',
										},
										{ label: 'name', value: 'name' },
										{
											label: 'given-name',
											value: 'given-name',
										},
										{
											label: 'family-name',
											value: 'family-name',
										},
										{ label: 'email', value: 'email' },
										{ label: 'tel', value: 'tel' },
										{
											label: 'organization',
											value: 'organization',
										},
										{
											label: 'street-address',
											value: 'street-address',
										},
										{
											label: 'postal-code',
											value: 'postal-code',
										},
										{
											label: 'address-level2 (cidade)',
											value: 'address-level2',
										},
										{
											label: 'address-level1 (estado)',
											value: 'address-level1',
										},
										{ label: 'url', value: 'url' },
										{ label: 'off', value: 'off' },
									] as { label: string; value: string }[]
								}
								onChange={ ( value: string ) =>
									setAttributes( { autofill: value } )
								}
							/>
						) }
					{ attributes.type === 'autocomplete' && (
						<TextControl
							label={ __( 'Placeholder', 'axellcore-atelier' ) }
							value={ attributes.placeholder }
							onChange={ ( value: string ) =>
								setAttributes( { placeholder: value } )
							}
						/>
					) }
					{ attributes.type !== 'hidden' && (
						<ToggleControl
							label={ __( 'Required', 'axellcore-atelier' ) }
							checked={ !! attributes.required }
							onChange={ ( value: boolean ) =>
								setAttributes( { required: value } )
							}
						/>
					) }
					{ attributes.type === 'autocomplete' && (
						<>
							<SelectControl
								label={ __(
									'Source post type',
									'axellcore-atelier'
								) }
								value={ attributes.sourcePostType }
								options={
									[
										{
											label: __(
												'Choose…',
												'axellcore-atelier'
											),
											value: '',
										},
										{
											label: __(
												'Resellers',
												'axellcore-atelier'
											),
											value: 'revendas',
										},
									] as { label: string; value: string }[]
								}
								onChange={ ( value: string ) =>
									setAttributes( { sourcePostType: value } )
								}
							/>
							<TextControl
								label={ __(
									'Label template',
									'axellcore-atelier'
								) }
								help={ __(
									'Tokens: [post_title], [tax:cidades], [tax:estados:uf], [meta:key]',
									'axellcore-atelier'
								) }
								value={ attributes.labelTemplate }
								onChange={ ( value: string ) =>
									setAttributes( { labelTemplate: value } )
								}
							/>
							<ToggleControl
								label={ __(
									'Allow "Not found"',
									'axellcore-atelier'
								) }
								help={ __(
									'Shows the option and a free text field for whoever does not find it.',
									'axellcore-atelier'
								) }
								checked={ attributes.allowNotFound }
								onChange={ ( value: boolean ) =>
									setAttributes( { allowNotFound: value } )
								}
							/>
						</>
					) }

					{ attributes.type === 'select' && (
						<>
							<TextareaControl
								label={ __(
									'Options (one per line: Label|value)',
									'axellcore-atelier'
								) }
								help={ __(
									'E.g.: Individual · CPF|cpf',
									'axellcore-atelier'
								) }
								value={ optionsToText( attributes.options ) }
								onChange={ ( value: string ) =>
									setAttributes( {
										options: textToOptions( value ),
									} )
								}
							/>
							<TextControl
								label={ __(
									'Field (name) that populates these options',
									'axellcore-atelier'
								) }
								help={ __(
									'Leave empty for a static list. If set, this select starts empty/disabled and assets/js/frontend.js fetches its options from the REST cities endpoint whenever that field changes.',
									'axellcore-atelier'
								) }
								value={ attributes.citiesSourceName }
								onChange={ ( value: string ) =>
									setAttributes( { citiesSourceName: value } )
								}
							/>
						</>
					) }
				</PanelBody>
				<PanelBody
					title={ __( 'Input mask (advanced)', 'axellcore-atelier' ) }
					initialOpen={ false }
				>
					<SelectControl
						label={ __( 'Mask', 'axellcore-atelier' ) }
						value={ attributes.mask }
						options={ MASK_OPTIONS }
						onChange={ ( value: string ) =>
							setAttributes( { mask: value } )
						}
					/>
					{ attributes.mask === 'cpf-cnpj' && (
						<TextControl
							label={ __(
								'Field (name) that decides CPF vs. CNPJ',
								'axellcore-atelier'
							) }
							help={ __(
								'Name of the select field whose value ("cpf"/"cnpj") drives this mask.',
								'axellcore-atelier'
							) }
							value={ attributes.maskSourceName }
							onChange={ ( value: string ) =>
								setAttributes( { maskSourceName: value } )
							}
						/>
					) }
				</PanelBody>
			</InspectorControls>
			{ ControlElement(
				attributes,
				false,
				setAttributes,
				blockProps,
				undefined,
				{ active: editingPlaceholder, set: setEditingPlaceholder }
			) }
		</>
	);
}
