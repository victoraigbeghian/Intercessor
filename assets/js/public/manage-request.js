/**
 * Manage My Request block — front end (1.2.0).
 *
 * Looks up a guest's prayer request by receipt code and lets them edit or
 * withdraw it through the receipt REST routes. The code is only ever sent in
 * a POST body. A code arriving in the URL fragment (#receipt=…, from the
 * confirmation email) is read once and cleared from the address bar so it
 * does not stay in the browser history or get shared with the page URL.
 *
 * All response text is inserted with textContent, never as HTML.
 *
 * @package Intercessor
 */
document.querySelectorAll( '[data-intercessor-manage]' ).forEach( function ( wrap, index ) {
	'use strict';

	const cfg    = window.intercessorManage || {};
	const t      = cfg.i18n || {};
	const lookup = wrap.querySelector( '.intercessor-manage-request__lookup' );
	if ( ! lookup || ! cfg.restUrl ) return;
	const input  = lookup.querySelector( 'input[name="code"]' );
	const msgs   = wrap.querySelector( '.intercessor-manage-request__messages' );
	const result = wrap.querySelector( '.intercessor-manage-request__result' );
	const lookupButton = lookup.querySelector( 'button[type="submit"]' );
	if ( ! input || ! msgs || ! result || ! lookupButton ) return;
	msgs.tabIndex = -1;

	let code = '';

	function el( tag, className, text ) {
		const node = document.createElement( tag );
		if ( className ) node.className = className;
		if ( text !== undefined ) node.textContent = text;
		return node;
	}

	function showMessage( text, type ) {
		msgs.textContent = '';
		if ( text ) {
			msgs.appendChild( el( 'div', 'intercessor-alert intercessor-alert--' + type, text ) );
			if ( type === 'error' ) msgs.focus();
		}
	}

	async function call( action, body ) {
		const res = await fetch( ( cfg.restUrl || '' ) + action, {
			method      : 'POST',
			credentials : 'same-origin',
			headers     : { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce || '' },
			body        : JSON.stringify( Object.assign( { code: code }, body || {} ) ),
		} );
		let json = {};
		try { json = await res.json(); } catch ( e ) { /* empty body */ }
		return { ok: res.ok, json: json };
	}

	function reset() {
		code = '';
		result.textContent = '';
		lookup.hidden = false;
		input.value = '';
		input.focus();
	}

	function renderRequest( req ) {
		result.textContent = '';
		lookup.hidden = true;

		const card = el( 'article', 'intercessor-manage-request__card' );
		const heading = el( 'h3', 'intercessor-manage-request__subject', req.subject );
		heading.tabIndex = -1;
		card.appendChild( heading );

		const meta = el( 'dl', 'intercessor-manage-request__meta' );
		[
			[ t.status || 'Status', req.status_label ],
			[ t.submitted || 'Submitted', req.date_created ],
			[ t.prayedFor || 'Prayed for', ( t.times || '%d times' ).replace( '%d', String( req.prayed_count ) ) ],
		].forEach( function ( pair ) {
			meta.appendChild( el( 'dt', '', pair[ 0 ] ) );
			meta.appendChild( el( 'dd', '', pair[ 1 ] ) );
		} );
		card.appendChild( meta );

		card.appendChild( el( 'p', 'intercessor-manage-request__content', req.content ) );

		// Answered prayer and praise report (1.2.0).
		if ( req.is_answered ) {
			card.insertBefore( el( 'span', 'intercessor-answered-badge', t.answered || 'Answered' ), meta );
			if ( req.praise_report ) {
				const praise = el( 'div', 'intercessor-manage-request__praise' );
				praise.appendChild( el( 'p', 'intercessor-manage-request__praise-title', t.praiseReport || 'Praise report' ) );
				praise.appendChild( el( 'p', 'intercessor-manage-request__praise-text', req.praise_report ) );
				if ( req.praise_status_label ) {
					praise.appendChild( el( 'p', 'intercessor-manage-request__note', req.praise_status_label ) );
				}
				card.appendChild( praise );
			}
		}

		const actions = el( 'div', 'intercessor-manage-request__actions' );
		const editBtn = el( 'button', 'intercessor-button', t.edit || 'Edit' );
		const ansBtn  = el( 'button', 'intercessor-button', req.is_answered ? ( t.praiseReport || 'Praise report' ) : ( t.markAnswered || 'Mark as answered' ) );
		const dropBtn = el( 'button', 'intercessor-button intercessor-button--danger', t.withdraw || 'Withdraw request' );
		const other   = el( 'button', 'intercessor-link-button', t.otherCode || 'Use a different code' );
		const buttons = req.status === 'rejected' ? [ editBtn, dropBtn, other ] : [ editBtn, ansBtn, dropBtn, other ];
		buttons.forEach( function ( b ) { b.type = 'button'; actions.appendChild( b ); } );
		card.appendChild( actions );

		editBtn.addEventListener( 'click', function () { renderEdit( req ); } );
		ansBtn.addEventListener( 'click', function () { renderAnswer( req ); } );
		dropBtn.addEventListener( 'click', withdraw );
		other.addEventListener( 'click', function () { showMessage( '', '' ); reset(); } );

		result.appendChild( card );
		heading.focus();
	}

	function renderEdit( req ) {
		result.textContent = '';

		const form = el( 'form', 'intercessor-manage-request__edit' );
		form.method = 'post';

		const subjField = el( 'div', 'intercessor-field' );
		const subjLabel = el( 'label', '', t.subject || 'Subject' );
		const subject   = el( 'input' );
		subject.type = 'text';
		subject.id = subjLabel.htmlFor = input.id + '-subject';
		subject.value = req.subject;
		subject.maxLength = 255;
		subject.required = true;
		subjField.appendChild( subjLabel );
		subjField.appendChild( subject );

		const bodyField = el( 'div', 'intercessor-field' );
		const bodyLabel = el( 'label', '', t.request || 'Prayer request' );
		const content   = el( 'textarea' );
		content.id = bodyLabel.htmlFor = input.id + '-content';
		content.rows = 6;
		content.value = req.content;
		content.required = true;
		bodyField.appendChild( bodyLabel );
		bodyField.appendChild( content );

		const note    = el( 'p', 'intercessor-manage-request__note', t.editNote || '' );
		const actions = el( 'div', 'intercessor-manage-request__actions' );
		const save    = el( 'button', 'intercessor-submit', t.save || 'Save changes' );
		const cancel  = el( 'button', 'intercessor-link-button', t.cancel || 'Cancel' );
		save.type = 'submit';
		cancel.type = 'button';
		actions.appendChild( save );
		actions.appendChild( cancel );

		[ subjField, bodyField, note, actions ].forEach( function ( n ) { form.appendChild( n ); } );
		result.appendChild( form );
		subject.focus();

		cancel.addEventListener( 'click', function () { renderRequest( req ); } );

		form.addEventListener( 'submit', async function ( e ) {
			e.preventDefault();
			save.disabled = true;
			try {
				const r = await call( 'update', { subject: subject.value, content: content.value } );
				if ( r.ok && r.json.request ) {
					showMessage( r.json.message, 'success' );
					renderRequest( r.json.request );
				} else {
					showMessage( r.json.message || t.error, 'error' );
				}
			} catch ( err ) {
				showMessage( t.networkError, 'error' );
			} finally {
				save.disabled = false;
			}
		} );
	}

	function renderAnswer( req ) {
		result.textContent = '';

		const form  = el( 'form', 'intercessor-manage-request__edit' );
		form.method = 'post';
		const field = el( 'div', 'intercessor-field' );
		const label = el( 'label', '', t.praiseLabel || 'Praise report (optional)' );
		const area  = el( 'textarea' );
		area.id = label.htmlFor = input.id + '-praise';
		area.rows = 5;
		area.maxLength = t.praiseMax || 5000;
		area.value = req.praise_report || '';
		field.appendChild( label );
		field.appendChild( area );

		const note    = el( 'p', 'intercessor-manage-request__note', t.praiseNote || '' );
		const actions = el( 'div', 'intercessor-manage-request__actions' );
		const save    = el( 'button', 'intercessor-submit', t.save || 'Save changes' );
		const undo    = el( 'button', 'intercessor-button', t.notAnswered || 'Not answered yet' );
		const cancel  = el( 'button', 'intercessor-link-button', t.cancel || 'Cancel' );
		save.type = 'submit';
		undo.type = cancel.type = 'button';
		actions.appendChild( save );
		if ( req.is_answered ) actions.appendChild( undo );
		actions.appendChild( cancel );

		[ field, note, actions ].forEach( function ( n ) { form.appendChild( n ); } );
		result.appendChild( form );
		area.focus();

		async function send( body, button ) {
			button.disabled = true;
			try {
				const r = await call( 'answer', body );
				if ( r.ok && r.json.request ) {
					showMessage( r.json.message, 'success' );
					renderRequest( r.json.request );
				} else {
					showMessage( r.json.message || t.error, 'error' );
				}
			} catch ( err ) {
				showMessage( t.networkError, 'error' );
			} finally {
				button.disabled = false;
			}
		}

		cancel.addEventListener( 'click', function () { renderRequest( req ); } );
		undo.addEventListener( 'click', function () { send( { answered: false }, undo ); } );
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			send( { answered: true, praise_report: area.value }, save );
		} );
	}

	async function withdraw() {
		// eslint-disable-next-line no-alert
		if ( ! window.confirm( t.confirmWithdraw || 'Withdraw this prayer request?' ) ) return;
		try {
			const r = await call( 'withdraw' );
			if ( r.ok ) {
				code = '';
				result.textContent = '';
				showMessage( r.json.message, 'success' );
			} else {
				showMessage( r.json.message || t.error, 'error' );
			}
		} catch ( err ) {
			showMessage( t.networkError, 'error' );
		}
	}

	async function find( value ) {
		if ( lookupButton.disabled ) return;
		code = value.trim();
		if ( ! code ) return;
		lookupButton.disabled = true;
		showMessage( '', '' );
		try {
			const r = await call( 'view' );
			if ( r.ok && r.json.request ) {
				renderRequest( r.json.request );
			} else {
				code = '';
				showMessage( r.json.message || t.error, 'error' );
			}
		} catch ( err ) {
			code = '';
			showMessage( t.networkError, 'error' );
		} finally {
			lookupButton.disabled = false;
		}
	}

	lookup.addEventListener( 'submit', function ( e ) {
		e.preventDefault();
		find( input.value );
	} );
	lookupButton.disabled = false;

	// Code from the emailed link: read it, then drop it from the address bar.
	const match = /^#receipt=([^&]+)/.exec( window.location.hash );
	if ( index === 0 && match ) {
		if ( window.history && window.history.replaceState ) {
			window.history.replaceState( null, '', window.location.pathname + window.location.search );
		}
		try {
			const disclosure = wrap.closest( 'details.intercessor-receipt-access' );
			if ( disclosure ) disclosure.open = true;
			input.value = decodeURIComponent( match[ 1 ] );
			find( input.value );
		} catch ( err ) {
			showMessage( t.error || 'An error occurred. Please try again.', 'error' );
		}
	}
} );
