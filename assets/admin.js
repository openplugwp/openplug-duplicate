/**
 * Makes the lists answer in place: the window opens over them, the copy appears under its original, and Undo takes it away.
 *
 * Without this file every link and form does the same by loading a page.
 */
( ( data ) => {
	if ( ! data ) {
		return;
	}
	const { toast } = window.openplug;

	/** Sends one of our links or forms in the background. Fails with a message to show. */
	const send = async ( values ) => {
		let answer;
		try {
			const response = await fetch( data.url, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams( values ) } );
			answer = await response.json();
		} catch ( error ) {
			throw new Error( data.failed );
		}
		if ( ! answer || ! answer.success ) {
			throw new Error( answer?.data?.message || data.failed );
		}
		return answer.data;
	};
	const query = ( address ) => [ ...new URL( address, location.href ).searchParams ];

	/** A message at the top of the page, for what went wrong. */
	const warn = ( text ) => {
		document.getElementById( 'openplug-duplicate-warning' )?.remove();
		const box = document.createElement( 'div' );
		const line = document.createElement( 'p' );
		box.id = 'openplug-duplicate-warning';
		box.className = 'notice notice-error';
		box.setAttribute( 'role', 'alert' );
		line.textContent = text;
		box.append( line );
		( document.querySelector( '.wp-header-end' ) || document.querySelector( '.wrap h1' ) ).after( box );
		box.scrollIntoView( { block: 'nearest' } );
	};

	/** Puts the new row under the one it comes from. */
	const show = ( made ) => {
		const original = made.row && document.getElementById( `post-${ made.after }` );
		if ( ! original ) {
			location.href = made.url;
			return;
		}
		const holder = document.createElement( 'tbody' );
		holder.innerHTML = made.row;
		const row = holder.querySelector( 'tr' );
		row.classList.add( 'openplug-duplicate-new' );
		const mark = document.createElement( 'span' );
		mark.className = 'openplug-tag';
		mark.textContent = data.new;
		row.querySelector( '.row-title' )?.after( ' ', mark );
		original.after( row );
		row.querySelector( '.row-title' )?.focus( { preventScroll: true } );
		row.scrollIntoView( { block: 'nearest' } );
		toast( made.text, made.undo ? async () => {
			try {
				const done = await send( query( made.undo ) );
				done.gone.forEach( ( id ) => document.getElementById( `post-${ id }` )?.remove() );
				done.kept.length ? warn( done.text ) : toast( done.text );
				original.querySelector( '.row-title' )?.focus( { preventScroll: true } );
			} catch ( error ) {
				warn( error.message );
			}
		} : null );
	};

	/** The window with the choices, over the list. */
	const open = async ( link ) => {
		const { html } = await send( query( link.href ) );
		const box = document.createElement( 'dialog' );
		box.className = 'openplug-dialog openplug-duplicate-dialog';
		box.innerHTML = html;
		box.setAttribute( 'aria-labelledby', 'openplug-duplicate-title' );
		box.addEventListener( 'close', () => {
			box.remove();
			link.focus();
		} );
		document.body.append( box );
		box.showModal();
		const first = box.querySelector( 'input[type="text"]' );
		first?.focus();
		first?.select();
	};

	document.addEventListener( 'click', async ( event ) => {
		const cancel = event.target.closest( 'dialog [data-openplug-cancel]' );
		if ( cancel ) {
			event.preventDefault();
			cancel.closest( 'dialog' ).close();
			return;
		}
		const link = event.target.closest( 'a[data-openplug-duplicate]' );
		if ( ! link || event.metaKey || event.ctrlKey || event.shiftKey ) {
			return;
		}
		event.preventDefault();
		if ( link.dataset.busy ) {
			return; // A second click must not make a second copy.
		}
		link.dataset.busy = '1';
		link.classList.add( 'openplug-duplicate-busy' );
		try {
			if ( new URL( link.href ).searchParams.get( 'action' ) === data.action ) {
				show( await send( query( link.href ) ) );
			} else {
				await open( link );
			}
		} catch ( error ) {
			warn( error.message );
		}
		delete link.dataset.busy;
		link.classList.remove( 'openplug-duplicate-busy' );
	} );

	document.addEventListener( 'submit', async ( event ) => {
		const form = event.target;
		const box = form.closest( 'dialog.openplug-duplicate-dialog' );
		if ( ! box ) {
			return;
		}
		event.preventDefault();
		const button = form.querySelector( '[type="submit"]' );
		const wrong = form.querySelector( '.openplug-wrong' );
		button.disabled = true;
		wrong.hidden = true;
		try {
			const made = await send( new FormData( form ) );
			box.close();
			show( made );
		} catch ( error ) {
			wrong.textContent = error.message;
			wrong.hidden = false;
			button.disabled = false;
		}
	} );

	// "New from a template" beside the button of WordPress.
	const fresh = window.openplugDuplicateNew;
	const add = fresh && document.querySelector( '.wrap .page-title-action' );
	if ( add ) {
		const link = document.createElement( 'a' );
		link.href = fresh.url;
		link.className = 'page-title-action';
		link.dataset.openplugDuplicate = '';
		link.textContent = fresh.label;
		add.after( ' ', link );
	}

	// Many copies: this page goes on with them while it is open.
	const running = document.querySelector( '[data-openplug-made]' );
	if ( running ) {
		const line = running.querySelector( '[role="status"]' );
		const stop = running.querySelector( '[data-openplug-stop]' );
		const values = { action: `${ data.action }_go_on`, made: running.dataset.openplugMade, _wpnonce: running.dataset.openplugKey };
		let stopping = false;
		stop?.addEventListener( 'click', () => {
			stopping = true;
			stop.disabled = true;
		} );
		( async () => {
			let left = 1;
			while ( left ) {
				try {
					const now = await send( stopping ? { ...values, stop: 1 } : values );
					left = now.left;
					line.textContent = now.text;
				} catch ( error ) {
					warn( error.message );
					return;
				}
			}
			// Loaded again with the same message, which now has Undo, and with the new rows.
			const address = new URL( location.href );
			address.searchParams.set( 'openplug_made', values.made );
			location.href = address;
		} )();
	}

	// Classic editor: the right title goes in its field, and is saved with the rest.
	document.querySelector( '[data-openplug-title]' )?.addEventListener( 'click', ( event ) => {
		const field = document.getElementById( 'title' );
		if ( field ) {
			field.value = event.target.dataset.openplugTitle;
			field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			event.target.closest( 'p' ).remove();
			field.focus();
		}
	} );
} )( window.openplugDuplicateList );
