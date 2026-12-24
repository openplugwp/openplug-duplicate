/**
 * In the block editor: Duplicate in the options menu, and what a copy still has of its original before it goes online.
 */
( ( wp, data ) => {
	if ( ! data ) {
		return;
	}
	const { createElement: el, Fragment, useEffect, useState } = wp.element;
	const { useSelect, select, dispatch, subscribe } = wp.data;
	const { Button } = wp.components;
	// These moved from wp.editPost to wp.editor in WordPress 6.6.
	const slot = ( name ) => ( wp.editor && wp.editor[ name ] ) || ( wp.editPost && wp.editPost[ name ] );
	const Item = slot( 'PluginMoreMenuItem' );
	const BeforePublish = slot( 'PluginPrePublishPanel' );
	const Panel = slot( 'PluginDocumentSettingPanel' );
	const editor = () => select( 'core/editor' );
	const post = ( path, body ) => wp.apiFetch( { path: `/openplug-duplicate/v1/${ path }`, method: 'POST', data: body } );

	// What just happened, with Undo.
	if ( data.story ) {
		dispatch( 'core/notices' ).createNotice( data.story.type, data.story.text, {
			id: 'openplug-duplicate-story',
			isDismissible: true,
			actions: data.story.links.map( ( [ url, label ] ) => ( { url, label } ) ),
		} );
	}

	const Duplicate = () => {
		// Until the first save there is nothing to copy.
		const saved = useSelect( ( get ) => ! get( 'core/editor' ).isEditedPostNew(), [] );
		return saved ? el( Item, { icon: 'admin-page', href: data.duplicate.url }, data.duplicate.label ) : null;
	};

	/** Asks the site what is left of the original in the text as it is now. */
	const check = () => post( 'check', {
		id: data.copy.id,
		title: editor().getEditedPostAttribute( 'title' ) || '',
		slug: editor().getEditedPostAttribute( 'slug' ) || '',
		content: editor().getEditedPostContent(),
	} );

	/** Corrects one thing in the editor: it goes on the site with the rest, when the person saves. */
	const correct = ( item ) => {
		if ( item.what === 'title' ) {
			dispatch( 'core/editor' ).editPost( { title: item.value } );
		} else if ( item.what === 'address' ) {
			dispatch( 'core/editor' ).editPost( { slug: item.value } );
		} else {
			dispatch( 'core/editor' ).resetEditorBlocks( wp.blocks.parse( item.value ) );
		}
	};

	const Check = () => {
		const [ items, setItems ] = useState( null );
		const look = () => check().then( setItems, () => setItems( [] ) );
		useEffect( () => {
			look();
		}, [] );
		let body;
		if ( ! items ) {
			body = el( 'p', {}, data.copy.checking );
		} else if ( ! items.length ) {
			body = el( 'p', {}, data.copy.good );
		} else {
			body = items.map( ( item ) => el( 'div', { key: item.what, style: { marginBottom: '16px' } },
				el( 'p', { style: { marginBottom: '8px' } }, item.text ),
				el( Button, { variant: 'secondary', onClick: () => {
					correct( item );
					look();
				} }, item.button ),
				' ',
				el( Button, { variant: 'link', onClick: () => post( 'fine', { id: data.copy.id, what: item.what } ).then( look, look ) }, data.copy.fine )
			) );
		}
		return el( BeforePublish, { title: data.copy.title, initialOpen: true }, el( 'p', {}, data.copy.text ), body );
	};

	// Who does not use the check before publishing is told right after.
	if ( data.copy ) {
		let status = editor().getCurrentPostAttribute( 'status' );
		subscribe( () => {
			const now = editor().getCurrentPostAttribute( 'status' );
			if ( ! now || now === status ) {
				return;
			}
			const before = status;
			status = now;
			if ( ! before || ! [ 'publish', 'future' ].includes( now ) || before === 'publish' ) {
				return;
			}
			check().then( ( items ) => items.forEach( ( item ) => dispatch( 'core/notices' ).createWarningNotice( `${ data.copy.online } ${ item.text }`, {
				id: `openplug-duplicate-${ item.what }`,
				actions: [ { label: item.button, onClick: () => {
					correct( item );
					dispatch( 'core/notices' ).removeNotice( `openplug-duplicate-${ item.what }` );
					dispatch( 'core/notices' ).createInfoNotice( data.copy.fixed, { type: 'snackbar' } );
				} } ],
			} ) ), () => {} );
		} );
	}

	/** Waits until the editor has saved everything, the boxes of other plugins included. */
	const settled = async () => {
		const busy = () => editor().isSavingPost() || !! select( 'core/edit-post' )?.isSavingMetaBoxes?.();
		for ( let quiet = 0; quiet < 3; ) {
			await new Promise( ( done ) => setTimeout( done, 200 ) );
			quiet = busy() ? 0 : quiet + 1;
		}
	};

	/** Puts the new version in its place, and opens the page that is online now. */
	let going = false;
	let asked = false; // With our button. With Publish, the site knows.
	const replace = async () => {
		if ( going ) {
			return;
		}
		going = true;
		const { createNotice, removeNotice } = dispatch( 'core/notices' );
		try {
			await settled();
			if ( ! asked || editor().didPostSaveRequestSucceed() ) {
				asked && createNotice( 'info', data.version.wait, { id: 'openplug-duplicate-wait', isDismissible: false } );
				const { url } = await post( 'replace', { id: data.version.id, if_pressed: ! asked } );
				if ( url ) {
					location.href = url;
					return; // Nothing more can start while the page goes away.
				}
			}
		} catch ( error ) {
			createNotice( 'error', error?.message || data.version.failed, { id: 'openplug-duplicate-failed' } );
		}
		removeNotice( 'openplug-duplicate-wait' );
		going = false;
		asked = false;
	};

	const Version = () => {
		const [ busy, setBusy ] = useState( false );
		return el( Fragment, {},
			el( 'p', {}, data.version.text ),
			data.version.warning ? el( 'p', {}, el( 'strong', {}, data.version.warning ) ) : null,
			el( 'p', {}, el( 'a', { href: data.version.see[ 0 ], target: '_blank', rel: 'noopener' }, data.version.see[ 1 ] ) ),
			data.version.button ? el( Button, { variant: 'secondary', disabled: busy, isBusy: busy, onClick: async () => {
				setBusy( true );
				asked = true; // Before saving: the end of it already calls replace().
				await dispatch( 'core/editor' ).savePost();
				await replace();
				setBusy( false );
			} }, data.version.button ) : null
		);
	};

	// Publish was pressed: the site took note, and waits for the editor to finish.
	if ( data.version ) {
		let saving = false;
		subscribe( () => {
			const now = editor().isSavingPost() && ! editor().isAutosavingPost();
			if ( saving && ! now ) {
				replace();
			}
			saving = now;
		} );
	}

	wp.plugins.registerPlugin( 'openplug-duplicate', {
		render: () => el( Fragment, {},
			data.duplicate && Item ? el( Duplicate ) : null,
			data.copy && BeforePublish ? el( Check ) : null,
			data.version && Panel ? el( Panel, { name: 'openplug-duplicate-version', title: data.version.title }, el( Version ) ) : null,
			data.version && BeforePublish ? el( BeforePublish, { title: data.version.title, initialOpen: true }, el( 'p', {}, data.version.text ), data.version.warning ? el( 'p', {}, el( 'strong', {}, data.version.warning ) ) : null ) : null
		),
	} );
} )( window.wp, window.openplugDuplicate );
