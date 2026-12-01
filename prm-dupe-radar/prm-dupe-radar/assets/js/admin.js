(function () {
	'use strict';

	var config = window.prmduraAdmin || {};
	var i18n = config.i18n || {};
	var activeDeleteButton = null;
	var activePostId = 0;

	function qs(selector, context) {
		return (context || document).querySelector(selector);
	}

	function qsa(selector, context) {
		return Array.prototype.slice.call((context || document).querySelectorAll(selector));
	}

	function openModal(modal) {
		if (!modal) {
			return;
		}
		modal.hidden = false;
		document.body.classList.add('prmdura-modal-open');
	}

	function closeModal(modal) {
		if (!modal) {
			return;
		}
		modal.hidden = true;
		if (!qs('.prmdura-modal:not([hidden])')) {
			document.body.classList.remove('prmdura-modal-open');
		}
	}

	function closeAllModals() {
		qsa('.prmdura-modal').forEach(function (modal) {
			closeModal(modal);
		});
	}

	function toggleGroup(button) {
		var section = button.closest('.prmdura-group');
		if (!section) {
			return;
		}
		var collapsed = section.classList.toggle('is-collapsed');
		button.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
	}

	function openDeleteModal(button) {
		var modal = qs('#prmdura-delete-modal');
		var titleNode = qs('.prmdura-modal__post-title strong', modal);
		var forceDelete = qs('#prmdura-force-delete', modal);

		if (!modal || !titleNode || !forceDelete) {
			return;
		}

		activeDeleteButton = button;
		activePostId = parseInt(button.getAttribute('data-post-id') || '0', 10);
		titleNode.textContent = button.getAttribute('data-post-title') || '';
		forceDelete.checked = false;
		openModal(modal);
	}

	function setDeleteLoading(isLoading) {
		var confirmButton = qs('.prmdura-modal__confirm-delete');
		if (!confirmButton) {
			return;
		}
		confirmButton.disabled = isLoading;
		confirmButton.textContent = isLoading ? (i18n.deleting || 'Deleting…') : (i18n.confirmDelete || 'Delete Post');
	}

	function removePostRow(postId) {
		var row = qs('tr[data-post-id="' + postId + '"]');
		if (!row) {
			return;
		}

		var tbody = row.parentElement;
		row.remove();

		if (!tbody || tbody.children.length > 1) {
			return;
		}

		var group = tbody.closest('.prmdura-group');
		if (group) {
			group.remove();
		}

		if (!qs('.prmdura-group')) {
			window.location.reload();
		}
	}

	function confirmDelete() {
		if (!activePostId || !config.ajaxUrl || !config.nonce) {
			return;
		}

		var forceDelete = qs('#prmdura-force-delete');
		var formData = new FormData();
		formData.append('action', 'prmdura_delete_post');
		formData.append('nonce', config.nonce);
		formData.append('post_id', String(activePostId));
		formData.append('force_delete', forceDelete && forceDelete.checked ? '1' : '0');

		setDeleteLoading(true);

		fetch(config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: formData
		})
			.then(function (response) {
				return response.json();
			})
			.then(function (payload) {
				if (!payload || !payload.success) {
					throw new Error((payload && payload.data && payload.data.message) || i18n.deleteFailed || 'Delete failed');
				}

				closeModal(qs('#prmdura-delete-modal'));
				removePostRow(activePostId);

				if (activeDeleteButton) {
					activeDeleteButton = null;
				}
				activePostId = 0;
			})
			.catch(function () {
				window.alert(i18n.deleteFailed || 'Unable to delete the post. Please try again.');
			})
			.finally(function () {
				setDeleteLoading(false);
			});
	}

	function openInfoModal(type) {
		var modal = qs('#prmdura-info-modal');
		var title = qs('#prmdura-info-modal-title', modal);
		var message = qs('.prmdura-modal__message', modal);

		if (!modal || !title || !message) {
			return;
		}

		if (type === 'help') {
			title.textContent = i18n.needHelpTitle || 'Need Help?';
			message.textContent = i18n.needHelpBody || '';
		} else {
			title.textContent = i18n.howItWorksTitle || 'How It Works';
			message.textContent = i18n.howItWorksBody || '';
		}

		openModal(modal);
	}

	document.addEventListener('click', function (event) {
		var target = event.target;

		if (!(target instanceof Element)) {
			return;
		}

		var toggle = target.closest('.prmdura-group-toggle');
		if (toggle) {
			event.preventDefault();
			toggleGroup(toggle);
			return;
		}

		var deleteButton = target.closest('.prmdura-delete-btn');
		if (deleteButton) {
			event.preventDefault();
			openDeleteModal(deleteButton);
			return;
		}

		var helpButton = target.closest('[data-prmdura-modal]');
		if (helpButton) {
			event.preventDefault();
			openInfoModal(helpButton.getAttribute('data-prmdura-modal'));
			return;
		}

		if (target.closest('[data-prmdura-close]')) {
			event.preventDefault();
			closeAllModals();
			return;
		}

		if (target.classList.contains('prmdura-modal__confirm-delete')) {
			event.preventDefault();
			confirmDelete();
		}
	});

	document.addEventListener('keydown', function (event) {
		if (event.key === 'Escape') {
			closeAllModals();
		}
	});
})();
