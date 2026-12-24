'use strict';

const { test } = require('node:test');
const assert = require('node:assert/strict');
const { AJAX_URL, openScreen } = require('./support/page');

/**
 * Checks that one request was sent, with exactly these fields.
 *
 * @param {Object} page   The page.
 * @param {string} action Action without the prefix.
 * @param {Array}  fields Name and value pairs after the action.
 */
function assertPosted(page, action, fields) {
	assert.equal(page.requests.length, 1);
	assert.equal(page.requests[0].method, 'POST');
	assert.equal(page.requests[0].url, AJAX_URL);
	assert.deepEqual(
		page.requests[0].fields.slice().sort(),
		[['action', `go_f4g_${action}`], ...fields].sort()
	);
	assert.deepEqual(page.otherErrors(), []);
}

for (const type of ['form', 'view']) {
	test(`${type}s: creating a folder posts the name as typed`, async () => {
		const page = await openScreen(type);
		page.$('#create-folder-form').trigger('submit');
		assertPosted(page, page.screen.create, [
			['folderName', 'R&D = 100%'],
			['nonce', 'n-create'],
		]);
	});

	test(`${type}s: renaming and deleting name the folder`, async () => {
		const renaming = await openScreen(type);
		renaming.$('#rename-folder-form').trigger('submit');
		assertPosted(renaming, renaming.screen.rename, [
			['folderID', '3'],
			['folderName', 'Renamed'],
			['nonce', 'n-rename'],
		]);

		const deleting = await openScreen(type);
		deleting.$('.delete-folder-button').trigger('click');
		assertPosted(deleting, deleting.screen.remove_folder, [
			['folderID', '4'],
			['nonce', 'n-delete'],
		]);
	});

	test(`${type}s: assigning posts every selected item`, async () => {
		const page = await openScreen(type);
		page.$(`#assign-${type}s-form`).trigger('submit');
		assertPosted(page, page.screen.assign, [
			['folderID', '3'],
			[`${type}IDs[]`, '5'],
			[`${type}IDs[]`, '7'],
			['nonce', 'n-assign'],
		]);
	});

	for (const button of ['remove', 'copy']) {
		test(`${type}s: ${button} posts the item and the open folder without asking`, async () => {
			const page = await openScreen(type);
			page.$(`[data-nonce="n-${button}"]`).trigger('click');
			assert.deepEqual(page.questions, []);
			assertPosted(page, page.screen[button], [
				[`${type}ID`, '5'],
				['folderID', '3'],
				['nonce', `n-${button}`],
			]);
		});
	}

	test(`${type}s: trashing asks first`, async () => {
		const page = await openScreen(type);
		page.answer = false;
		page.$('[data-nonce="n-trash"]').trigger('click');
		assert.equal(page.questions.length, 1);
		assert.equal(page.requests.length, 0);

		page.answer = true;
		page.$('[data-nonce="n-trash"]').trigger('click');
		assertPosted(page, page.screen.trash, [
			[`${type}ID`, '5'],
			['folderID', '3'],
			['nonce', 'n-trash'],
		]);
	});

	test(`${type}s: the page reloads only after success`, async () => {
		for (const [json, status, reloads] of [
			[{ success: true }, 200, 1],
			[{ success: false, data: { message: 'No' } }, 200, 0],
			[{ success: false }, 403, 0],
		]) {
			const page = await openScreen(type);
			page.$('#create-folder-form').trigger('submit');
			assert.equal(page.reloads(), 0);
			page.requests[0].answer(json, status);
			assert.equal(page.reloads(), reloads);
			assert.equal(page.logged.length, 1 - reloads);
			assert.equal(page.window.document.body.style.cursor, 'default');
		}
	});

	test(`${type}s: a refused action says why`, async () => {
		const page = await openScreen(type);
		const notice = () =>
			page.window.document.querySelector('.gops-notices').textContent;
		const refused = (message) => ({ success: false, data: { message } });
		page.$('#create-folder-form').trigger('submit');
		page.requests[0].answer(refused('That name <b>is</b> taken.'), 403);
		assert.equal(notice(), 'That name <b>is</b> taken.');
		page.$('#create-folder-form').trigger('submit');
		page.requests[1].answer(refused('Gone.'));
		assert.equal(notice(), 'Gone.');
		page.$('#create-folder-form').trigger('submit');
		page.requests[2].answer('0', 500);
		assert.match(notice(), /Something went wrong/);
	});

	test(`${type}s: dragging saves the order on screen`, async () => {
		const page = await openScreen(type);
		const [rows, folders] = page.sortables;
		assert.ok(rows.element.classList.contains(`sortable-${type}s`));
		rows.options.onEnd();
		assertPosted(page, page.screen.save_order, [
			['folder_id', '3'],
			['nonce', 'n-order'],
			['order[]', '6'],
			['order[]', '5'],
		]);

		page.requests.length = 0;
		folders.element.append(folders.element.firstElementChild);
		folders.options.onEnd();
		assertPosted(page, page.screen.save_folder_order, [
			['nonce', 'n-folder-order'],
			['order[]', '4'],
			['order[]', '3'],
		]);
	});

	test(`${type}s: clicking a shortcode copies it`, async () => {
		const page = await openScreen(type);
		page.$('.copyable').trigger('click');
		assert.deepEqual(page.copied, ['[shortcode id="5"]']);
	});
}
