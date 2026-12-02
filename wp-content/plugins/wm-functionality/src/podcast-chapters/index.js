import { Notice, TextareaControl } from '@wordpress/components';
import { store as coreDataStore, useEntityProp } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { PluginDocumentSettingPanel } from '@wordpress/editor';
import { __ } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';

const META_KEY = 'wm_podcast_chapters';
const SERIES_QUERY = { slug: 'webmasters-fm', _fields: 'id' };

function hasValidChapters( value ) {
	let previous = -1;
	for ( const line of value.split( /\r\n|\r|\n/ ) ) {
		const text = line.trim();
		if ( ! text ) {
			continue;
		}
		const match = /^(?:(\d{1,3}):)?(\d{1,2}):([0-5]\d)[ \t]+(.+)$/.exec(
			text
		);
		if ( ! match ) {
			return false;
		}
		const [ , hours, minutes, seconds, title ] = match;
		const start =
			Number( hours || 0 ) * 3600 +
			Number( minutes ) * 60 +
			Number( seconds );
		if (
			( hours !== undefined && Number( minutes ) > 59 ) ||
			! title.replace( /<[^>]*>/g, '' ).trim() ||
			start <= previous ||
			( previous < 0 && start !== 0 )
		) {
			return false;
		}
		previous = start;
	}
	return true;
}

function PodcastChaptersPanel() {
	const [ meta, setMeta ] = useEntityProp( 'postType', 'post', 'meta' );
	const [ series ] = useEntityProp( 'postType', 'post', 'series' );
	const seriesId = useSelect(
		( select ) =>
			select( coreDataStore ).getEntityRecords(
				'taxonomy',
				'series',
				SERIES_QUERY
			)?.[ 0 ]?.id,
		[]
	);

	if ( ! seriesId || ! series?.includes( seriesId ) || ! meta ) {
		return null;
	}

	const value = meta[ META_KEY ] ?? '';

	return (
		<PluginDocumentSettingPanel
			name="wm-podcast-chapters"
			title={ __( 'Podcast chapters', 'wm-functionality' ) }
		>
			<TextareaControl
				label={ __(
					'Chapter timestamps and titles',
					'wm-functionality'
				) }
				help={ __(
					'Paste one chapter per line: 00:00 Introduction. Use H:MM:SS for longer episodes. Leave blank to remove chapters.',
					'wm-functionality'
				) }
				value={ value }
				rows={ 9 }
				maxLength={ 64000 }
				onChange={ ( next ) =>
					setMeta( { ...meta, [ META_KEY ]: next } )
				}
				__nextHasNoMarginBottom
			/>
			{ ! hasValidChapters( value ) && (
				<Notice status="error" isDismissible={ false }>
					{ __(
						'Start at 00:00. Each line needs a timestamp and title, and timestamps must be in increasing order.',
						'wm-functionality'
					) }
				</Notice>
			) }
		</PluginDocumentSettingPanel>
	);
}

registerPlugin( 'wm-podcast-chapters', { render: PodcastChaptersPanel } );
