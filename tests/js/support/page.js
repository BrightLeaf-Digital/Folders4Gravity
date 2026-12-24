'use strict';

/*
 * Loads a folder script into a jsdom page with the jQuery WordPress ships and a scripted server.
 * Requests are caught below jQuery, so tests see the body as it is sent.
 */
const fs = require('node:fs');
const path = require('node:path');

const pluginRoot = path.resolve(__dirname, '../../..');
const siteRoot = path.resolve(pluginRoot, '../../..');

/**
 * jsdom comes from the GravityOps core checkout beside wp-content, whose own suite (and so the
 * release gate) already needs it, instead of a second node_modules here.
 *
 * @return {Object} The jsdom module.
 */
function loadJsdom() {
	const candidates = [
		process.env.JSDOM_MODULE,
		'jsdom',
		path.join(siteRoot, 'gravityops/node_modules/jsdom'),
	].filter(Boolean);
	for (const candidate of candidates) {
		try {
			return require(candidate);
		} catch (error) {
			if (error.code !== 'MODULE_NOT_FOUND') {
				throw error;
			}
		}
	}
	throw new Error(
		'jsdom not found. Run "npm ci" in the gravityops checkout, or set JSDOM_MODULE to its path.'
	);
}

const { JSDOM, VirtualConsole } = loadJsdom();
const jquerySource = fs.readFileSync(
	process.env.JQUERY_FILE ||
		path.join(siteRoot, 'wp-includes/js/jquery/jquery.js'),
	'utf8'
);

const AJAX_URL = 'https://example.test/wp-admin/admin-ajax.php';

// Both screens have the same parts under different names.
const SCREENS = {
	form: {
		script: 'folders_script.js',
		assign: 'assign_forms_to_folder',
		remove: 'remove_form_from_folder',
		copy: 'duplicate_form',
		trash: 'trash_form',
		rename: 'rename_folder',
		create: 'create_folder',
		remove_folder: 'delete_folder',
		save_order: 'save_form_order',
		save_folder_order: 'save_folder_order',
		order_config: 'FOLDERS4GRAVITY_FOLDER_ORDER',
	},
	view: {
		script: 'views_folders_script.js',
		assign: 'assign_views_to_folder',
		remove: 'remove_view_from_folder',
		copy: 'clone_view',
		trash: 'trash_view',
		rename: 'rename_view_folder',
		create: 'create_view_folder',
		remove_folder: 'delete_view_folder',
		save_order: 'save_view_order',
		save_folder_order: 'save_views_folder_order',
		order_config: 'FOLDERS4GRAVITY_VIEWS_FOLDER_ORDER',
	},
};

const markup = (type, screen) => `
<div class="gops-notices" aria-live="polite"></div>
<ul class="gf-sortable-folders">
	<li class="gf-folder-item" data-folder-id="3"></li>
	<li class="gf-folder-item" data-folder-id="4"><button class="delete-folder-button" data-folder-id="4" data-nonce="n-delete"></button></li>
</ul>
<form id="create-folder-form"><input name="folder_name" value="R&amp;D = 100%"><input type="hidden" name="nonce" value="n-create"></form>
<form id="rename-folder-form"><input name="folder_name" value="Renamed"><input type="hidden" name="folder_id" value="3"><input type="hidden" name="nonce" value="n-rename"></form>
<form id="assign-${type}s-form">
	<select name="${type}_ids[]" multiple><option value="5" selected></option><option value="6"></option><option value="7" selected></option></select>
	<input type="hidden" name="folder_id" value="3"><input type="hidden" name="nonce" value="n-assign">
</form>
<table><tbody class="sortable-${type}s">
	<tr data-${type}-id="6"></tr>
	<tr data-${type}-id="5"><td>
		<code class="copyable"> [shortcode id="5"] </code>
		${['remove', 'copy', 'trash']
			.map(
				(name) =>
					`<button class="update-${type}" data-action="go_f4g_${screen[name]}" data-${type}-id="5" data-nonce="n-${name}"></button>`
			)
			.join('')}
	</td></tr>
</tbody></table>`;

/**
 * Opens folder 3 on the form or the View screen.
 *
 * @param {string} type 'form' or 'view'.
 * @return {Promise<Object>} The page: window, $, requests, and helpers.
 */
async function openScreen(type) {
	const screen = SCREENS[type];
	const errors = [];
	const logged = [];
	const virtualConsole = new VirtualConsole();
	virtualConsole.on('jsdomError', (error) => errors.push(error.message));
	virtualConsole.on('error', (...message) => logged.push(message));
	const { window } = new JSDOM(
		`<!DOCTYPE html><html><body>${markup(type, screen)}</body></html>`,
		{
			url: 'https://example.test/wp-admin/admin.php?page=folders&folder_id=3',
			runScripts: 'outside-only',
			virtualConsole,
		}
	);
	const page = {
		window,
		screen,
		logged,
		requests: [],
		sortables: [],
		questions: [],
		copied: [],
		answer: true,
		// jsdom cannot navigate; it reports the attempt instead.
		reloads: () =>
			errors.filter((message) => /navigation/.test(message)).length,
		otherErrors: () =>
			errors.filter((message) => !/navigation/.test(message)),
	};

	window.XMLHttpRequest = class {
		open(method, url) {
			this.method = method;
			this.url = url;
		}
		setRequestHeader() {}
		getAllResponseHeaders() {
			return 'content-type: application/json\r\n';
		}
		send(data) {
			this.fields = Array.from(new URLSearchParams(data));
			page.requests.push(this);
		}
		abort() {}
		// Test side: the server's answer.
		answer(json, status = 200) {
			this.status = status;
			this.statusText = String(status);
			this.responseText = JSON.stringify(json);
			this.onload();
		}
	};
	window.confirm = (question) => {
		page.questions.push(question);
		return page.answer;
	};
	Object.defineProperty(window.navigator, 'clipboard', {
		value: {
			writeText: async (text) => {
				page.copied.push(text);
			},
		},
	});
	window.Sortable = {
		create: (element, options) => page.sortables.push({ element, options }),
	};
	window.scrollTo = () => {}; // jsdom has none.
	window.ajaxurl = AJAX_URL;
	window.FOLDERS4GRAVITY = { folder_id: 3, nonce: 'n-order' };
	window[screen.order_config] = { nonce: 'n-folder-order' };

	window.eval(jquerySource);
	window.eval(
		fs.readFileSync(
			path.join(pluginRoot, 'assets/js', screen.script),
			'utf8'
		)
	);
	page.$ = window.jQuery;
	await new Promise((resolve) => page.$(resolve));
	return page;
}

module.exports = { AJAX_URL, openScreen };
