import { useState, useEffect } from '@wordpress/element';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
	PanelBody,
	ToggleControl,
	SelectControl,
	Button,
	Spinner,
	TextControl,
	Notice,
	Placeholder,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';

/* global cfStreamSettings */

const ASPECT_OPTIONS = [
	{ label: '16:9 — Landscape', value: '16:9' },
	{ label: '9:16 — Portrait',  value: '9:16' },
	{ label: '4:3',              value: '4:3'  },
	{ label: '1:1 — Square',     value: '1:1'  },
];

// Editor thumbnail preview styles per aspect ratio.
// Portrait/square cap the preview column width so it doesn't overflow.
function previewThumbStyle( aspect ) {
	if ( aspect === '9:16' ) {
		return { position: 'relative', width: 'min(160px, calc(200px * 9 / 16))', aspectRatio: '9/16', flexShrink: 0 };
	}
	if ( aspect === '1:1' ) {
		return { position: 'relative', width: '160px', aspectRatio: '1/1', flexShrink: 0 };
	}
	return { position: 'relative', flex: '0 0 200px', width: '200px', aspectRatio: aspect.replace( ':', '/' ), flexShrink: 0 };
}

export default function Edit( { attributes, setAttributes } ) {
	const {
		videoUid, videoTitle, aspectRatio,
		controls, autoplay, loop, muted, preload, lazy,
	} = attributes;

	const blockProps  = useBlockProps( { className: 'cf-stream-edit' } );
	const settings    = window.cfStreamSettings || {};
	const customerCode = settings.customerCode || 'srned4fml3cl8zf1';
	const configured  = settings.configured !== false;

	const [ picking, setPicking ] = useState( false );
	const [ videos,  setVideos  ] = useState( [] );
	const [ loading, setLoading ] = useState( false );
	const [ error,   setError   ] = useState( null );
	const [ search,  setSearch  ] = useState( '' );

	useEffect( () => {
		if ( ! picking ) return;
		setLoading( true );
		setError( null );
		apiFetch( { path: '/cf-stream/v1/videos' } )
			.then( data => {
				setVideos( data.videos || [] );
				setLoading( false );
			} )
			.catch( err => {
				setError( err.message || __( 'Failed to load videos.' ) );
				setLoading( false );
			} );
	}, [ picking ] );

	const filtered = search
		? videos.filter( v => v.name.toLowerCase().includes( search.toLowerCase() ) )
		: videos;

	// Inspector sidebar — always rendered
	const inspector = (
		<InspectorControls>
			<PanelBody title={ __( 'Playback' ) } initialOpen={ true }>
				<SelectControl
					label={ __( 'Aspect Ratio' ) }
					value={ aspectRatio }
					options={ ASPECT_OPTIONS }
					onChange={ v => setAttributes( { aspectRatio: v } ) }
				/>
				<ToggleControl
					label={ __( 'Show controls' ) }
					checked={ controls }
					onChange={ v => setAttributes( { controls: v } ) }
				/>
				<ToggleControl
					label={ __( 'Autoplay' ) }
					checked={ autoplay }
					onChange={ v => setAttributes( { autoplay: v } ) }
				/>
				<ToggleControl
					label={ __( 'Loop' ) }
					checked={ loop }
					onChange={ v => setAttributes( { loop: v } ) }
				/>
				<ToggleControl
					label={ __( 'Muted' ) }
					checked={ muted }
					onChange={ v => setAttributes( { muted: v } ) }
				/>
				<ToggleControl
					label={ __( 'Preload' ) }
					checked={ preload }
					onChange={ v => setAttributes( { preload: v } ) }
				/>
				<ToggleControl
					label={ __( 'Lazy load' ) }
					checked={ lazy }
					onChange={ v => setAttributes( { lazy: v } ) }
				/>
			</PanelBody>
		</InspectorControls>
	);

	// Not configured
	if ( ! configured ) {
		return (
			<div { ...blockProps }>
				{ inspector }
				<Placeholder
					icon="video-alt3"
					label={ __( 'CF Stream Video' ) }
					instructions={ __( 'Add your Cloudflare credentials under Settings → CF Stream, then return here to pick a video.' ) }
				/>
			</div>
		);
	}

	// Video picker overlay
	if ( picking ) {
		return (
			<div { ...blockProps }>
				{ inspector }
				<div className="cf-stream-picker">
					<div className="cf-stream-picker-header">
						<strong>{ __( 'Select a Video' ) }</strong>
						{ videoUid && (
							<Button variant="tertiary" onClick={ () => setPicking( false ) }>
								{ __( 'Cancel' ) }
							</Button>
						) }
					</div>
					<TextControl
						placeholder={ __( 'Search by name…' ) }
						value={ search }
						onChange={ setSearch }
					/>
					{ error && (
						<Notice status="error" isDismissible={ false }>{ error }</Notice>
					) }
					{ loading ? (
						<div className="cf-stream-loading"><Spinner /></div>
					) : (
						<div className="cf-stream-grid">
							{ filtered.map( video => (
								<button
									key={ video.uid }
									className="cf-stream-item"
									onClick={ () => {
										setAttributes( { videoUid: video.uid, videoTitle: video.name } );
										setPicking( false );
									} }
								>
									<img
										src={ video.thumbnail }
										alt={ video.name }
										onError={ e => { e.currentTarget.style.opacity = '0'; } }
									/>
									<span>{ video.name }</span>
								</button>
							) ) }
							{ ! loading && filtered.length === 0 && (
								<p className="cf-stream-empty">{ __( 'No videos found.' ) }</p>
							) }
						</div>
					) }
				</div>
			</div>
		);
	}

	// No video selected yet
	if ( ! videoUid ) {
		return (
			<div { ...blockProps }>
				{ inspector }
				<Placeholder icon="video-alt3" label={ __( 'CF Stream Video' ) }>
					<Button variant="primary" onClick={ () => setPicking( true ) }>
						{ __( 'Select a Video' ) }
					</Button>
				</Placeholder>
			</div>
		);
	}

	// Video selected — show preview
	return (
		<div { ...blockProps }>
			{ inspector }
			<div className="cf-stream-preview-wrap">
				<div className="cf-stream-preview-thumb" style={ previewThumbStyle( aspectRatio ) }>
					<img
						src={ `https://customer-${ customerCode }.cloudflarestream.com/${ videoUid }/thumbnails/thumbnail.jpg` }
						alt={ videoTitle }
					/>
					<div className="cf-stream-play-icon">▶</div>
				</div>
				<div className="cf-stream-preview-meta">
					<span className="cf-stream-preview-title">{ videoTitle || videoUid }</span>
					<Button variant="secondary" onClick={ () => setPicking( true ) }>
						{ __( 'Change Video' ) }
					</Button>
				</div>
			</div>
		</div>
	);
}
