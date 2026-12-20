'use strict';

const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { test } = require( 'node:test' );
const { JSDOM } = require( 'jsdom' );

const source = name => fs.readFileSync( path.join( __dirname, '../../assets/js/public', name ), 'utf8' );
const settle = () => new Promise( resolve => setImmediate( resolve ) );

function submit( window, form ) {
	const event = new window.Event( 'submit', { bubbles: true, cancelable: true } );
	form.dispatchEvent( event );
	assert.equal( event.defaultPrevented, true );
}

test( 'repeated prayer forms send independent POSTs and reset their own captcha', async () => {
	const markup = [ 'First sample', 'Second sample' ].map( ( value, id ) => `
		<div data-intercessor-form>
			<div class="intercessor-form-messages"></div>
			<form class="intercessor-form" method="post">
				<input name="subject" value="${value}">
				<input name="nonce" value="nonce-${id}">
				<div class="intercessor-recaptcha-widget" data-sitekey="test-site-key"></div>
				<button type="submit" class="intercessor-submit" disabled>Send</button>
			</form>
		</div>
	` ).join( '' );
	const { window } = new JSDOM( markup, { runScripts: 'outside-only', url: 'https://example.test/prayer/' } );
	try {
		const requests = [];
		const widgets = [];
		const resets = [];
		window.intercessorForm = { ajaxUrl: '/wp-admin/admin-ajax.php', recaptchaActive: true, recaptchaV: 'v2' };
		window.grecaptcha = {
			ready: callback => callback(),
			render: element => widgets.push( element ) - 1,
			reset: id => resets.push( id ),
		};
		window.fetch = async ( url, options ) => {
			const subject = options.body.get( 'subject' );
			requests.push( [ url, options.method, subject, options.body.get( 'nonce' ) ] );
			return { json: async () => ( { success: true, data: { message: 'Saved ' + subject } } ) };
		};
		window.eval( source( 'prayer-form.js' ) );

		for ( const form of window.document.querySelectorAll( 'form' ) ) {
			assert.equal( form.querySelector( 'button' ).disabled, false );
			submit( window, form );
			await settle();
		}
		assert.deepEqual( requests, [
			[ '/wp-admin/admin-ajax.php', 'POST', 'First sample', 'nonce-0' ],
			[ '/wp-admin/admin-ajax.php', 'POST', 'Second sample', 'nonce-1' ],
		] );
		assert.equal( widgets.length, 2 );
		assert.deepEqual( resets, [ 0, 1 ] );
		assert.deepEqual(
			[ ...window.document.querySelectorAll( '.intercessor-form-messages' ) ].map( node => node.textContent ),
			[ 'Saved First sample', 'Saved Second sample' ],
		);
		assert.equal( window.location.search, '' );
	} finally {
		window.close();
	}
} );

test( 'repeated receipt widgets keep lookup credentials in separate POST bodies', async () => {
	const markup = [ 'sample-one', 'sample-two' ].map( code => `
		<div data-intercessor-manage>
			<form class="intercessor-manage-request__lookup" method="post">
				<input id="${code}" name="code" value="${code}">
				<button type="submit" disabled>Find</button>
			</form>
			<div class="intercessor-manage-request__messages"></div>
			<div class="intercessor-manage-request__result"></div>
		</div>
	` ).join( '' );
	const { window } = new JSDOM( markup, { runScripts: 'outside-only', url: 'https://example.test/manage/' } );
	try {
		const requests = [];
		window.intercessorManage = { restUrl: '/wp-json/intercessor/v1/receipt/' };
		window.fetch = async ( url, options ) => {
			const code = JSON.parse( options.body ).code;
			requests.push( [ url, options.method, code ] );
			return { ok: false, json: async () => ( { message: 'Lookup result ' + code } ) };
		};
		window.eval( source( 'manage-request.js' ) );

		for ( const form of window.document.querySelectorAll( 'form' ) ) {
			assert.equal( form.querySelector( 'button' ).disabled, false );
			submit( window, form );
			await settle();
		}
		assert.deepEqual( requests, [
			[ '/wp-json/intercessor/v1/receipt/view', 'POST', 'sample-one' ],
			[ '/wp-json/intercessor/v1/receipt/view', 'POST', 'sample-two' ],
		] );
		assert.deepEqual(
			[ ...window.document.querySelectorAll( '.intercessor-manage-request__messages' ) ].map( node => node.textContent ),
			[ 'Lookup result sample-one', 'Lookup result sample-two' ],
		);
		assert.equal( window.location.search, '' );
		assert.equal( window.document.activeElement.textContent, 'Lookup result sample-two' );
	} finally {
		window.close();
	}
} );

test( 'a receipt link opens the disclosure and sends its code only in a POST body', async () => {
	const markup = `
		<details class="intercessor-receipt-access">
			<summary>Use a receipt code</summary>
			<div data-intercessor-manage>
				<form class="intercessor-manage-request__lookup" method="post">
					<input name="code">
					<button type="submit" disabled>Find</button>
				</form>
				<div class="intercessor-manage-request__messages"></div>
				<div class="intercessor-manage-request__result"></div>
			</div>
		</details>
	`;
	const { window } = new JSDOM( markup, { runScripts: 'outside-only', url: 'https://example.test/requests/?page_id=6#receipt=synthetic-code' } );
	try {
		const requests = [];
		window.intercessorManage = { restUrl: '/wp-json/intercessor/v1/receipt/' };
		window.fetch = async ( url, options ) => {
			requests.push( [ url, options.method, JSON.parse( options.body ) ] );
			return { ok: false, json: async () => ( { message: 'Synthetic response' } ) };
		};
		window.eval( source( 'manage-request.js' ) );
		await settle();
		assert.equal( window.document.querySelector( 'details' ).open, true );
		assert.equal( window.location.hash, '' );
		assert.equal( window.location.search, '?page_id=6' );
		assert.deepEqual( requests, [ [ '/wp-json/intercessor/v1/receipt/view', 'POST', { code: 'synthetic-code' } ] ] );
	} finally {
		window.close();
	}
} );

test( 'a newly issued receipt receives focus after a successful submission', async () => {
	const markup = `
		<div data-intercessor-form>
			<div class="intercessor-form-messages"></div>
			<form class="intercessor-form" method="post">
				<input name="subject" required value="Sample">
				<button type="submit" class="intercessor-submit">Send</button>
			</form>
		</div>
	`;
	const { window } = new JSDOM( markup, { runScripts: 'outside-only', url: 'https://example.test/prayer/' } );
	try {
		window.intercessorForm = { ajaxUrl: '/wp-admin/admin-ajax.php' };
		window.fetch = async () => ( {
			json: async () => ( { success: true, data: { message: 'Saved', receipt_code: 'synthetic-receipt' } } ),
		} );
		window.eval( source( 'prayer-form.js' ) );
		submit( window, window.document.querySelector( 'form' ) );
		await settle();
		assert.equal( window.document.activeElement.textContent, 'Your receipt code' );
		assert.equal( window.document.querySelector( '.intercessor-receipt__code' ).value, 'synthetic-receipt' );
	} finally {
		window.close();
	}
} );

test( 'prayer team cards track their own updates and restore controls after an error', async () => {
	const markup = [ '17', '18' ].map( id => `
		<div class="intercessor-team">
			<p class="intercessor-team__live" role="status"></p>
			<div class="intercessor-team__item">
				<button class="intercessor-team-pray" data-request-id="${id}" disabled>
					<span class="intercessor-team-pray__label">I prayed</span>
				</button>
				<span class="intercessor-team__count"></span>
			</div>
		</div>
	` ).join( '' );
	const { window } = new JSDOM( markup, { runScripts: 'outside-only', url: 'https://example.test/team/' } );
	try {
		const requests = [];
		window.intercessorTeam = {
			ajaxUrl: '/wp-admin/admin-ajax.php',
			action: 'intercessor_admin_record_prayer',
			nonce: 'synthetic-nonce',
			i18n: { praying: 'Recording', one: 'One prayer', many: '%d prayers', again: 'Pray again', today: 'Prayed today', thanks: 'Saved', error: 'Could not save' },
		};
		window.fetch = async ( url, options ) => {
			const id = options.body.get( 'request_id' );
			requests.push( [ url, options.method, id, options.body.get( 'nonce' ) ] );
			return id === '17'
				? { ok: true, json: async () => ( { success: true, data: { total: 1 } } ) }
				: { ok: false, json: async () => ( { success: false, data: { message: 'Unavailable' } } ) };
		};
		window.eval( source( 'prayer-team.js' ) );
		const buttons = [ ...window.document.querySelectorAll( 'button' ) ];
		assert.ok( buttons.every( button => ! button.disabled ) );
		buttons.forEach( button => button.click() );
		await new Promise( resolve => setTimeout( resolve, 75 ) );
		assert.deepEqual( requests, [
			[ '/wp-admin/admin-ajax.php', 'POST', '17', 'synthetic-nonce' ],
			[ '/wp-admin/admin-ajax.php', 'POST', '18', 'synthetic-nonce' ],
		] );
		assert.deepEqual( buttons.map( button => button.textContent.trim() ), [ 'Pray again', 'I prayed' ] );
		assert.ok( buttons.every( button => ! button.disabled && ! button.hasAttribute( 'aria-busy' ) ) );
		assert.deepEqual( [ ...window.document.querySelectorAll( '[role=status]' ) ].map( node => node.textContent ), [ 'Saved', 'Unavailable' ] );
		assert.equal( window.location.search, '' );
	} finally {
		window.close();
	}
} );
