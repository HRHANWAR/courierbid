(function () {
	'use strict';

	var config = window.courierbidPortal || {};

	function setState(node, tone, message) {
		if (!node) {
			return;
		}
		node.removeAttribute('hidden');
		node.className = 'cb-form-status cb-form-status--' + tone;
		node.textContent = message;
		if (node.matches('[data-cb-quote-status]')) {
			document.body.classList.add('has-cb-quote-status');
		}
	}

	function parseJsonResponse(response, fallbackMessage) {
		return response.text().then(function (text) {
			var body = null;
			if (text) {
				try {
					body = JSON.parse(text);
				} catch (error) {
					throw new Error(fallbackMessage);
				}
			}
			if (!response.ok) {
				throw new Error((body && body.message) || fallbackMessage);
			}
			return body || {};
		});
	}

	function request(path, options) {
		options = options || {};
		options.credentials = 'same-origin';
		options.headers = Object.assign(
			{
				'Content-Type': 'application/json',
				'X-WP-Nonce': config.nonce || ''
			},
			options.headers || {}
		);

		return fetch((config.restUrl || '/wp-json/') + path.replace(/^\//, ''), options).then(function (response) {
			return parseJsonResponse(response, 'Request failed.');
		});
	}

	function requestFormData(path, formData) {
		return fetch((config.restUrl || '/wp-json/') + path.replace(/^\//, ''), {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'X-WP-Nonce': config.nonce || ''
			},
			body: formData
		}).then(function (response) {
			return parseJsonResponse(response, 'Upload failed.');
		});
	}

	function clear(node) {
		while (node && node.firstChild) {
			node.removeChild(node.firstChild);
		}
	}

	function buttonClasses(variant, state) {
		var classes = ['cb-button', 'cb-portal-button', 'cb-button-md'];
		if (variant === 'primary') {
			classes.push('cb-button-contained', 'cb-portal-button--primary', 'cb-button-primary');
		} else if (variant === 'secondary') {
			classes.push('cb-button-secondary');
		} else if (variant === 'outline') {
			classes.push('cb-button-outlined', 'cb-button-outline');
		} else if (variant === 'ghost') {
			classes.push('cb-button-text', 'cb-button-ghost');
		} else if (variant === 'warning') {
			classes.push('cb-button-warning');
		} else if (variant === 'danger') {
			classes.push('cb-button-destructive', 'cb-button-danger');
		} else if (variant === 'muted') {
			classes.push('cb-button-muted');
		} else if (variant === 'success') {
			classes.push('cb-button-success');
		}
		if (state) {
			classes.push(state);
		}
		return classes.join(' ');
	}

	function normalizeLiveRows(rows) {
		if (!Array.isArray(rows) && rows && typeof rows === 'object' && Object.prototype.hasOwnProperty.call(rows, 'id')) {
			return [rows];
		}

		if (!Array.isArray(rows) && rows && typeof rows === 'object') {
			return Object.keys(rows).map(function (key) {
				return { public_id: key.replace(/_/g, ' '), status: rows[key], live_summary: true };
			});
		}

		return rows || [];
	}

	function loadStripeJs() {
		if (window.Stripe) {
			return Promise.resolve(window.Stripe);
		}

		return new Promise(function (resolve, reject) {
			var existing = document.querySelector('script[data-cb-stripe-js]');
			if (existing) {
				existing.addEventListener('load', function () {
					resolve(window.Stripe);
				});
				existing.addEventListener('error', reject);
				return;
			}

			var script = document.createElement('script');
			script.src = 'https://js.stripe.com/v3/';
			script.async = true;
			script.setAttribute('data-cb-stripe-js', 'true');
			script.addEventListener('load', function () {
				resolve(window.Stripe);
			});
			script.addEventListener('error', reject);
			document.head.appendChild(script);
		});
	}

	function acceptBid(panel, row, button) {
		var status = panel.querySelector('[data-cb-live-status]');
		var jobId = row && row.job_id;
		var bidId = row && row.id;
		if (!jobId || !bidId) {
			setState(status, 'error', 'This bid cannot be accepted because the live bid identifiers are missing.');
			return;
		}

		setState(status, 'warning', 'Accepting bid through the safe backend endpoint...');
		button.disabled = true;
		request('/courierbid/v1/jobs/' + encodeURIComponent(jobId) + '/bids/' + encodeURIComponent(bidId) + '/accept', {
			method: 'POST',
			body: '{}'
		})
			.then(function (body) {
				var data = (body && body.data) || {};
				setState(status, 'success', data.message || 'Bid accepted. Payment is required before the courier can start.');
				button.textContent = 'Accepted - payment required';
				button.disabled = true;
				button.setAttribute('aria-disabled', 'true');
				button.className = buttonClasses('success', 'is-disabled');
			})
			.catch(function (error) {
				setState(status, 'error', error.message || 'Bid could not be accepted.');
				button.disabled = false;
			});
	}

	function createCheckoutPanel(panel, row, checkout, button) {
		var status = panel.querySelector('[data-cb-live-status]');
		var target = button.parentNode;
		var existing = target.querySelector('[data-cb-checkout-panel]');
		if (existing) {
			existing.remove();
		}

		var wrapper = document.createElement('div');
		var amount = document.createElement('p');
		var cardMount = document.createElement('div');
		var confirm = document.createElement('button');
		var note = document.createElement('p');
		wrapper.className = 'cb-checkout-panel';
		wrapper.setAttribute('data-cb-checkout-panel', 'true');
		amount.textContent = 'Server-calculated amount: ' + (checkout.amount_display || 'Amount pending');
		cardMount.className = 'cb-checkout-card-element';
		confirm.type = 'button';
		confirm.className = buttonClasses('primary');
		confirm.textContent = 'Confirm test payment';
		note.className = 'cb-portal-note';
		note.textContent = 'Courier contact and pickup stay locked until the backend receives verified payment confirmation.';
		wrapper.appendChild(amount);
		wrapper.appendChild(cardMount);
		wrapper.appendChild(confirm);
		wrapper.appendChild(note);
		target.appendChild(wrapper);

		loadStripeJs()
			.then(function (StripeConstructor) {
				var stripe = StripeConstructor(checkout.publishable_key);
				var elements = stripe.elements();
				var card = elements.create('card');
				card.mount(cardMount);
				confirm.addEventListener('click', function () {
					setState(status, 'warning', 'Confirming test payment with Stripe...');
					confirm.disabled = true;
					stripe.confirmCardPayment(checkout.client_secret, {
						payment_method: {
							card: card
						}
					}).then(function (result) {
						if (result.error) {
							setState(status, 'error', result.error.message || 'Stripe could not confirm this payment.');
							confirm.disabled = false;
							return;
						}
						setState(status, 'success', 'Payment submitted. Final job status updates only after the verified Stripe webhook is processed.');
						confirm.disabled = true;
					});
				});
			})
			.catch(function () {
				setState(status, 'error', 'Stripe.js could not be loaded. PaymentIntent was created server-side, but card confirmation is unavailable.');
				confirm.disabled = true;
			});
	}

	function startCheckout(panel, row, button) {
		var status = panel.querySelector('[data-cb-live-status]');
		var jobId = row && row.id;
		if (!jobId) {
			setState(status, 'error', 'Checkout cannot start because the live job identifier is missing.');
			return;
		}

		setState(status, 'warning', 'Creating secure test PaymentIntent...');
		button.disabled = true;
		request('/courierbid/v1/jobs/' + encodeURIComponent(jobId) + '/payment-intent', {
			method: 'POST',
			body: '{}'
		})
			.then(function (body) {
				var checkout = (body && body.data) || {};
				setState(status, 'success', 'PaymentIntent ready. Amount: ' + (checkout.amount_display || 'server-calculated amount') + '.');
				createCheckoutPanel(panel, row, checkout, button);
			})
			.catch(function (error) {
				setState(status, 'error', error.message || 'Checkout could not be started.');
				button.disabled = false;
			});
	}

	function uploadProof(panel, row, proofType, input, button) {
		var status = panel.querySelector('[data-cb-live-status]');
		var jobId = row && row.id;
		var file = input && input.files && input.files[0];
		if (!jobId || !file) {
			setState(status, 'error', 'Choose a proof image before uploading.');
			return;
		}

		var formData = new FormData();
		formData.append('proof_file', file);
		formData.append('notes', proofType + ' proof uploaded from courier portal.');
		setState(status, 'warning', 'Uploading ' + proofType + ' proof through the secure backend endpoint...');
		button.disabled = true;
		requestFormData('/courierbid/v1/jobs/' + encodeURIComponent(jobId) + '/proof/' + encodeURIComponent(proofType), formData)
			.then(function (body) {
				var data = (body && body.data) || {};
				setState(status, 'success', 'Proof uploaded. Job status is now ' + (data.new_job_status || 'updated') + '. Payout remains disabled.');
				button.textContent = proofType === 'pickup' ? 'Pickup proof uploaded' : 'Delivery proof uploaded';
				button.disabled = true;
				button.setAttribute('aria-disabled', 'true');
			})
			.catch(function (error) {
				setState(status, 'error', error.message || 'Proof upload failed.');
				button.disabled = false;
			});
	}

	function appendProofControls(panel, item, row) {
		var delivery = row.delivery_status || {};
		var controls = document.createElement('div');
		var pickupInput = document.createElement('input');
		var pickupButton = document.createElement('button');
		var deliveryInput = document.createElement('input');
		var deliveryButton = document.createElement('button');
		var payoutNote = document.createElement('p');

		controls.className = 'cb-proof-upload-panel';
		pickupInput.type = 'file';
		pickupInput.accept = 'image/jpeg,image/png';
		pickupInput.disabled = !delivery.can_upload_pickup_proof;
		pickupButton.type = 'button';
		pickupButton.className = delivery.can_upload_pickup_proof ? buttonClasses('primary') : buttonClasses('warning', 'is-locked');
		pickupButton.textContent = delivery.can_upload_pickup_proof ? 'Upload pickup proof' : 'Pickup proof locked';
		pickupButton.disabled = !delivery.can_upload_pickup_proof;
		pickupButton.setAttribute('aria-disabled', delivery.can_upload_pickup_proof ? 'false' : 'true');
		pickupButton.addEventListener('click', function () {
			uploadProof(panel, row, 'pickup', pickupInput, pickupButton);
		});

		deliveryInput.type = 'file';
		deliveryInput.accept = 'image/jpeg,image/png';
		deliveryInput.disabled = !delivery.can_upload_delivery_proof;
		deliveryButton.type = 'button';
		deliveryButton.className = delivery.can_upload_delivery_proof ? buttonClasses('primary') : buttonClasses('warning', 'is-locked');
		deliveryButton.textContent = delivery.can_upload_delivery_proof ? 'Upload delivery proof' : 'Delivery proof locked';
		deliveryButton.disabled = !delivery.can_upload_delivery_proof;
		deliveryButton.setAttribute('aria-disabled', delivery.can_upload_delivery_proof ? 'false' : 'true');
		deliveryButton.addEventListener('click', function () {
			uploadProof(panel, row, 'delivery', deliveryInput, deliveryButton);
		});

		payoutNote.className = 'cb-portal-note';
		payoutNote.textContent = delivery.payment_confirmed ? 'Payment confirmed. Payout release remains disabled until a later audited stage.' : 'Payment is not confirmed, so pickup and delivery proof actions stay locked.';

		controls.appendChild(pickupInput);
		controls.appendChild(pickupButton);
		controls.appendChild(deliveryInput);
		controls.appendChild(deliveryButton);
		controls.appendChild(payoutNote);
		item.appendChild(controls);
	}

	function appendPayoutStatus(panel, item, row, isAdminReview) {
		var details = document.createElement('div');
		var amount = document.createElement('p');
		var reason = document.createElement('p');
		var button = document.createElement('button');
		details.className = 'cb-payout-readiness-panel';
		amount.textContent = 'Server-calculated payout: ' + (row.amount_display || 'GBP 0.00');
		reason.textContent = 'Blocked reason: ' + (row.payout_blocked_reason || 'Payout locked');
		button.type = 'button';
		button.className = buttonClasses('warning', 'is-locked');
		button.textContent = isAdminReview ? 'Payout locked' : 'Payout locked';
		button.disabled = true;
		button.setAttribute('aria-disabled', 'true');
		details.appendChild(amount);
		details.appendChild(reason);
		details.appendChild(button);
		item.appendChild(details);
	}

	function completeJob(panel, row, button, isAdmin) {
		var status = panel.querySelector('[data-cb-live-status]');
		var jobId = row && row.id;
		var body = {};
		if (!jobId) {
			setState(status, 'error', 'Completion cannot be confirmed because the job identifier is missing.');
			return;
		}
		if (isAdmin) {
			body.reason = window.prompt('Admin completion approval reason') || '';
			if (!body.reason.trim()) {
				setState(status, 'error', 'Admin completion approval requires a reason.');
				return;
			}
		}
		setState(status, 'warning', isAdmin ? 'Submitting admin completion approval...' : 'Confirming delivery completion...');
		button.disabled = true;
		request(isAdmin ? '/courierbid/v1/admin/jobs/' + encodeURIComponent(jobId) + '/approve-completion' : '/courierbid/v1/jobs/' + encodeURIComponent(jobId) + '/complete', {
			method: 'POST',
			body: JSON.stringify(body)
		})
			.then(function (bodyResponse) {
				var data = (bodyResponse && bodyResponse.data) || {};
				setState(status, 'success', 'Completion confirmed. Job status is now ' + (data.new_job_status || 'completed') + '. Payout remains gated.');
				button.textContent = isAdmin ? 'Completion approved' : 'Completion confirmed';
				button.disabled = true;
				button.setAttribute('aria-disabled', 'true');
			})
			.catch(function (error) {
				setState(status, 'error', error.message || 'Completion could not be confirmed.');
				button.disabled = false;
			});
	}

	function openDispute(panel, row, button) {
		var status = panel.querySelector('[data-cb-live-status]');
		var jobId = row && row.id;
		var reason = window.prompt('Dispute reason/category') || '';
		if (!jobId) {
			setState(status, 'error', 'Dispute cannot be opened because the job identifier is missing.');
			return;
		}
		if (!reason.trim()) {
			setState(status, 'error', 'A dispute reason is required.');
			return;
		}
		setState(status, 'warning', 'Opening dispute through the safe backend endpoint...');
		button.disabled = true;
		request('/courierbid/v1/jobs/' + encodeURIComponent(jobId) + '/disputes', {
			method: 'POST',
			body: JSON.stringify({ reason: reason.trim(), description: 'Opened from portal UI.' })
		})
			.then(function (body) {
				setState(status, 'success', 'Dispute opened. ID: ' + (body.dispute_id || 'created') + '. Payout remains blocked.');
				button.textContent = 'Dispute opened';
				button.disabled = true;
				button.setAttribute('aria-disabled', 'true');
			})
			.catch(function (error) {
				setState(status, 'error', error.message || 'Dispute could not be opened.');
				button.disabled = false;
			});
	}

	function appendCompletionDisputeControls(panel, item, row, isAdmin) {
		var completion = row.completion_status || {};
		var controls = document.createElement('div');
		var completeButton = document.createElement('button');
		var disputeButton = document.createElement('button');
		var note = document.createElement('p');
		var canComplete = isAdmin ? completion.can_admin_approve_completion : completion.can_confirm_completion;
		controls.className = 'cb-completion-dispute-panel';
		completeButton.type = 'button';
		completeButton.className = canComplete ? buttonClasses('primary') : buttonClasses('warning', 'is-locked');
		completeButton.textContent = isAdmin ? (canComplete ? 'Approve completion' : 'Completion approval locked') : (canComplete ? 'Confirm delivery complete' : 'Completion locked');
		completeButton.disabled = !canComplete;
		completeButton.setAttribute('aria-disabled', canComplete ? 'false' : 'true');
		completeButton.addEventListener('click', function () {
			completeJob(panel, row, completeButton, isAdmin);
		});
		disputeButton.type = 'button';
		disputeButton.className = completion.can_open_dispute && !isAdmin ? buttonClasses('danger') : buttonClasses('muted', 'is-locked');
		disputeButton.textContent = completion.can_open_dispute ? 'Open dispute' : 'Dispute unavailable';
		disputeButton.disabled = !completion.can_open_dispute || isAdmin;
		disputeButton.setAttribute('aria-disabled', (!completion.can_open_dispute || isAdmin) ? 'true' : 'false');
		disputeButton.addEventListener('click', function () {
			openDispute(panel, row, disputeButton);
		});
		note.className = 'cb-portal-note';
		var refund = row.refund_status || {};
		note.textContent = completion.active_dispute ? 'Active dispute: payout and completion are blocked.' : 'Completion and dispute actions are enforced by backend checks.';
		if (refund.refund_status && refund.refund_status !== 'none') {
			note.textContent += ' Refund status: ' + refund.refund_status + '.';
		}
		controls.appendChild(completeButton);
		controls.appendChild(disputeButton);
		controls.appendChild(note);
		item.appendChild(controls);
	}

	function resolveDispute(panel, row, outcomeSelect, reasonInput, button) {
		var status = panel.querySelector('[data-cb-live-status]');
		var disputeId = row && row.id;
		var outcome = outcomeSelect && outcomeSelect.value;
		var reason = reasonInput && reasonInput.value;
		if (!disputeId) {
			setState(status, 'error', 'Dispute resolution cannot run because the dispute identifier is missing.');
			return;
		}
		if (!outcome || !reason || reason.trim().length < 10) {
			setState(status, 'error', 'Choose an outcome and enter a reason of at least 10 characters.');
			return;
		}
		setState(status, 'warning', 'Recording dispute outcome. No Stripe refund or payout release will run.');
		button.disabled = true;
		request('/courierbid/v1/admin/disputes/' + encodeURIComponent(disputeId) + '/resolve', {
			method: 'POST',
			body: JSON.stringify({ outcome: outcome, reason: reason.trim() })
		})
			.then(function (body) {
				var data = (body && body.data) || {};
				var refundResult = data.refund || {};
				var refundStatus = refundResult.status ? ' Refund status: ' + refundResult.status + '.' : '';
				setState(status, 'success', 'Dispute outcome recorded. Stripe refund executed: no.' + refundStatus);
				button.textContent = 'Outcome recorded';
				button.disabled = true;
				button.setAttribute('aria-disabled', 'true');
			})
			.catch(function (error) {
				setState(status, 'error', error.message || 'Dispute outcome could not be recorded.');
				button.disabled = false;
			});
	}

	function appendDisputeResolutionControls(panel, item, row) {
		var controls = document.createElement('div');
		var outcome = document.createElement('select');
		var reason = document.createElement('textarea');
		var button = document.createElement('button');
		var refundButton = document.createElement('button');
		var note = document.createElement('p');
		var canResolve = row.can_resolve;
		var refund = row.refund_status || {};
		controls.className = 'cb-dispute-resolution-panel';
		[
			['', 'Choose outcome'],
			['customer_refund_required', 'Customer refund required'],
			['courier_completion_approved', 'Courier completion approved'],
			['no_refund_close', 'Close - no refund'],
			['needs_more_evidence', 'Needs more evidence'],
			['escalated', 'Escalated']
		].forEach(function (option) {
			var node = document.createElement('option');
			node.value = option[0];
			node.textContent = option[1];
			outcome.appendChild(node);
		});
		outcome.disabled = !canResolve;
		reason.placeholder = 'Admin reason, audit note, or evidence request';
		reason.rows = 3;
		reason.disabled = !canResolve;
		button.type = 'button';
		button.className = canResolve ? buttonClasses('primary') : buttonClasses('warning', 'is-locked');
		button.textContent = canResolve ? 'Record dispute outcome' : 'Resolution locked';
		button.disabled = !canResolve;
		button.setAttribute('aria-disabled', canResolve ? 'false' : 'true');
		button.addEventListener('click', function () {
			resolveDispute(panel, row, outcome, reason, button);
		});
		refundButton.type = 'button';
		refundButton.className = refund.can_process_refund ? buttonClasses('danger') : buttonClasses('warning', 'is-locked');
		refundButton.textContent = refund.can_process_refund ? 'Process test refund' : 'Refund locked';
		refundButton.disabled = !refund.can_process_refund;
		refundButton.setAttribute('aria-disabled', refund.can_process_refund ? 'false' : 'true');
		refundButton.addEventListener('click', function () {
			processRefund(panel, refund, refundButton);
		});
		note.className = 'cb-portal-note';
		note.textContent = refund.refund_status && refund.refund_status !== 'none' ? 'Refund status: ' + refund.refund_status + '. Stripe refund ID: ' + (refund.stripe_refund_id || 'not created') + '.' : 'Refund-required outcomes create preparation records. Stripe test refunds use server-side amounts only.';
		controls.appendChild(outcome);
		controls.appendChild(reason);
		controls.appendChild(button);
		controls.appendChild(refundButton);
		controls.appendChild(note);
		item.appendChild(controls);
	}

	function processRefund(panel, refund, button) {
		var status = panel.querySelector('[data-cb-live-status]');
		var refundId = refund && refund.refund_id;
		if (!refundId) {
			setState(status, 'error', 'Refund cannot be processed because the refund identifier is missing.');
			return;
		}
		if (!window.confirm('Process this Stripe test-mode refund using the server-side amount?')) {
			return;
		}
		setState(status, 'warning', 'Processing Stripe test-mode refund...');
		button.disabled = true;
		request('/courierbid/v1/admin/refunds/' + encodeURIComponent(refundId) + '/process', {
			method: 'POST',
			body: '{}'
		})
			.then(function (body) {
				var data = (body && body.data) || {};
				var result = data.refund || {};
				setState(status, 'success', 'Test refund status: ' + (result.status || 'updated') + '. Payout remains blocked.');
				button.textContent = 'Refund recorded';
				button.disabled = true;
				button.setAttribute('aria-disabled', 'true');
				button.className = buttonClasses('success', 'is-disabled');
			})
			.catch(function (error) {
				setState(status, 'error', error.message || 'Refund could not be processed.');
				button.disabled = false;
			});
	}

	function renderRows(panel, rows, emptyText) {
		var target = panel.querySelector('[data-cb-live-rows]');
		if (!target) {
			return;
		}

		rows = normalizeLiveRows(rows);
		clear(target);
		if (!rows || !rows.length) {
			var empty = document.createElement('div');
			var icon = document.createElement('span');
			var title = document.createElement('h3');
			var copy = document.createElement('p');
			var emptyTitle = panel.getAttribute('data-cb-empty-title') || 'No jobs yet';
			var emptyCopy = panel.getAttribute('data-cb-empty-text') || emptyText;
			empty.className = 'cb-empty-state cb-state cb-state--empty';
			empty.setAttribute('role', 'status');
			icon.className = 'cb-state__icon';
			icon.setAttribute('aria-hidden', 'true');
			icon.textContent = '0';
			title.textContent = emptyTitle;
			copy.textContent = emptyCopy;
			empty.appendChild(icon);
			empty.appendChild(title);
			empty.appendChild(copy);
			target.appendChild(empty);
			return;
		}

		var liveActions = panel.getAttribute('data-cb-live-actions') || '';

		function safeArea(value) {
			var text = String(value || '').trim();
			var postcode = text.match(/\b([A-Z]{1,2}\d[A-Z\d]?)\s*\d?[A-Z]{0,2}\b/i);
			if (postcode && postcode[1]) {
				return postcode[1].toUpperCase();
			}
			if (text.indexOf(',') !== -1) {
				return text.split(',').pop().trim();
			}
			return text.split(/\s+/).slice(-2).join(' ');
		}

		rows.slice(0, 8).forEach(function (row) {
			var item = document.createElement('article');
			var title = document.createElement('strong');
			var route = document.createElement('span');
			var status = document.createElement('em');
			var pickup = safeArea(row.pickup_address);
			var delivery = safeArea(row.delivery_address);
			item.className = 'cb-live-row';
			title.textContent = row.public_id || (row.id ? 'Job ' + row.id : 'Job');
			route.textContent = row.live_summary ? 'Read-only count' : [pickup, delivery].filter(Boolean).join(' -> ') || 'Safe job summary';
			status.textContent = Object.prototype.hasOwnProperty.call(row, 'status') ? String(row.status) : 'open';
			item.appendChild(title);
			item.appendChild(route);
			item.appendChild(status);
			if (liveActions === 'accept-bids') {
				var acceptButton = document.createElement('button');
				acceptButton.type = 'button';
				acceptButton.className = row.can_accept ? buttonClasses('primary') : buttonClasses('warning', 'is-locked');
				acceptButton.textContent = row.can_accept ? 'Accept bid' : 'Accept bid locked';
				acceptButton.disabled = !row.can_accept;
				acceptButton.setAttribute('aria-disabled', row.can_accept ? 'false' : 'true');
				acceptButton.addEventListener('click', function () {
					acceptBid(panel, row, acceptButton);
				});
				item.appendChild(acceptButton);
			}
			if (liveActions.indexOf('checkout-jobs') !== -1) {
				var checkoutButton = document.createElement('button');
				checkoutButton.type = 'button';
				checkoutButton.className = row.checkout_available ? buttonClasses('primary') : buttonClasses('warning', 'is-locked');
				checkoutButton.textContent = row.checkout_available ? 'Proceed to payment' : 'Payment not ready';
				checkoutButton.disabled = !row.checkout_available;
				checkoutButton.setAttribute('aria-disabled', row.checkout_available ? 'false' : 'true');
				checkoutButton.addEventListener('click', function () {
					startCheckout(panel, row, checkoutButton);
				});
				item.appendChild(checkoutButton);
			}
			if (liveActions.indexOf('delivery-proofs') !== -1) {
				appendProofControls(panel, item, row);
			}
			if (liveActions.indexOf('completion-dispute') !== -1) {
				appendCompletionDisputeControls(panel, item, row, false);
			}
			if (liveActions.indexOf('admin-completion-review') !== -1) {
				appendCompletionDisputeControls(panel, item, row, true);
			}
			if (liveActions.indexOf('dispute-resolution') !== -1) {
				appendDisputeResolutionControls(panel, item, row);
			}
			if (liveActions.indexOf('payout-review') !== -1) {
				appendPayoutStatus(panel, item, row, true);
			}
			if (liveActions.indexOf('payout-status') !== -1) {
				appendPayoutStatus(panel, item, row, false);
			}
			target.appendChild(item);
		});
	}

	function initLivePanels() {
		document.querySelectorAll('[data-cb-live-panel]').forEach(function (panel) {
			var route = panel.getAttribute('data-cb-live-route');
			var status = panel.querySelector('[data-cb-live-status]');
			if (!route) {
				return;
			}

			setState(status, 'warning', 'Loading live marketplace data...');
			request(route)
				.then(function (body) {
					var rows = (body && body.data) || [];
					var normalizedRows = normalizeLiveRows(rows);
					var emptyTitle = panel.getAttribute('data-cb-empty-title') || 'No live records found';
					var loadedText = panel.getAttribute('data-cb-loaded-text') || 'Live marketplace data loaded.';
					renderRows(panel, normalizedRows, 'No live records are available yet.');
					setState(status, 'success', normalizedRows.length ? loadedText : emptyTitle);
				})
				.catch(function (error) {
					setState(status, 'error', error.message || 'Could not load live marketplace data.');
				});
		});
	}

	function initCustomerJobForms() {
		document.querySelectorAll('[data-cb-rest-form="customer-job"]').forEach(function (form) {
			form.addEventListener('submit', function (event) {
				event.preventDefault();
				var status = form.querySelector('[data-cb-form-status]');
				var button = form.querySelector('button[type="submit"]');
				var data = Object.fromEntries(new FormData(form).entries());
				var missing = [];

				form.querySelectorAll('[required]').forEach(function (field) {
					var isMissing = !String(field.value || '').trim();
					field.setAttribute('aria-invalid', isMissing ? 'true' : 'false');
					if (isMissing) {
						missing.push(field);
					}
				});

				if (missing.length) {
					setState(status, 'error', 'Complete the required pickup, delivery, service, item, and bidding window fields before publishing.');
					missing[0].focus();
					return;
				}

				setState(status, 'warning', 'Submitting job through /courierbid/v1/jobs...');
				if (button) {
					button.disabled = true;
				}

				request('/courierbid/v1/jobs', {
					method: 'POST',
					body: JSON.stringify(data)
				})
					.then(function (body) {
						setState(status, 'success', 'Job created. ID: ' + body.job_id + '.');
						form.reset();
					})
					.catch(function (error) {
						setState(status, 'error', error.message || 'Could not create job.');
					})
					.finally(function () {
						if (button) {
							button.disabled = false;
						}
					});
			});
		});
	}

	function initCourierBidForms() {
		document.querySelectorAll('[data-cb-rest-form="courier-bid"]').forEach(function (form) {
			form.addEventListener('submit', function (event) {
				event.preventDefault();
				var status = form.querySelector('[data-cb-form-status]');
				var button = form.querySelector('button[type="submit"]');
				var jobId = form.getAttribute('data-cb-job-id');
				var data = Object.fromEntries(new FormData(form).entries());

				setState(status, 'warning', 'Submitting bid through /courierbid/v1/jobs/' + jobId + '/bids...');
				if (button) {
					button.disabled = true;
				}

				request('/courierbid/v1/jobs/' + jobId + '/bids', {
					method: 'POST',
					body: JSON.stringify(data)
				})
					.then(function (body) {
						setState(status, 'success', 'Bid submitted. ID: ' + body.bid_id + '.');
						form.reset();
					})
					.catch(function (error) {
						setState(status, 'error', error.message || 'Could not submit bid.');
					})
					.finally(function () {
						if (button) {
							button.disabled = false;
						}
					});
			});
		});
	}

	function initRestActions() {
		document.querySelectorAll('[data-cb-rest-action]').forEach(function (button) {
			button.addEventListener('click', function () {
				var route = button.getAttribute('data-cb-rest-action');
				var status = document.querySelector(button.getAttribute('data-cb-status-target')) || button.parentNode.querySelector('[data-cb-form-status]');
				if (!route) {
					return;
				}

				setState(status, 'warning', 'Sending action to ' + route + '...');
				button.disabled = true;
				request(route, { method: 'POST', body: '{}' })
					.then(function () {
						setState(status, 'success', 'Action completed through ' + route + '.');
					})
					.catch(function (error) {
						setState(status, 'error', error.message || 'Action failed.');
					})
					.finally(function () {
						button.disabled = false;
					});
			});
		});
	}

	function formatPublicStat(value, format) {
		if (format === 'percent') {
			return String(value || 0) + '%';
		}
		if (format === 'minutes') {
			return String(value || 0) + ' min';
		}
		if (format === 'currency') {
			return 'GBP ' + Number(value || 0).toLocaleString();
		}
		if (format === 'plus') {
			return Number(value || 0).toLocaleString() + '+';
		}
		return String(value || '');
	}

	function initPublicData() {
		var statNodes = document.querySelectorAll('[data-cb-public-stat]');
		if (!statNodes.length && !document.querySelector('[data-cb-public-testimonials], [data-cb-public-faq], [data-cb-live-bids]')) {
			return;
		}

		request('/courierbid/v1/public/stats')
			.then(function (body) {
				var stats = (body && body.data) || {};
				statNodes.forEach(function (node) {
					var key = node.getAttribute('data-cb-public-stat');
					var format = node.getAttribute('data-cb-public-format') || 'number';
					if (Object.prototype.hasOwnProperty.call(stats, key)) {
						node.textContent = formatPublicStat(stats[key], format);
					}
				});
			})
			.catch(function () {
				// Keep safe server-rendered/static fallbacks when public data is unavailable.
			});

		document.querySelectorAll('[data-cb-public-testimonials]').forEach(function (target) {
			request('/courierbid/v1/public/testimonials')
				.then(function (body) {
					var rows = (body && body.data) || [];
					if (!rows.length) {
						return;
					}
					clear(target);
					rows.slice(0, 3).forEach(function (row) {
						var article = document.createElement('article');
						var stars = document.createElement('p');
						var quote = document.createElement('blockquote');
						var name = document.createElement('strong');
						var role = document.createElement('span');
						article.className = 'cb-card cb-testimonial';
						stars.textContent = '*****';
						quote.textContent = row.quote || '';
						name.textContent = row.name || '';
						role.textContent = row.role || '';
						article.appendChild(stars);
						article.appendChild(quote);
						article.appendChild(name);
						article.appendChild(role);
						target.appendChild(article);
					});
				})
				.catch(function () {});
		});

		document.querySelectorAll('[data-cb-public-faq]').forEach(function (target) {
			var page = target.getAttribute('data-cb-public-faq') || 'home';
			request('/courierbid/v1/public/faqs?page=' + encodeURIComponent(page))
				.then(function (body) {
					var rows = (body && body.data) || [];
					if (!rows.length) {
						return;
					}
					clear(target);
					rows.slice(0, 6).forEach(function (row, index) {
						var item = document.createElement('details');
						var summary = document.createElement('summary');
						var answer = document.createElement('p');
						if (index === 0) {
							item.open = true;
						}
						summary.textContent = row.question || '';
						answer.textContent = row.answer || '';
						item.appendChild(summary);
						item.appendChild(answer);
						target.appendChild(item);
					});
				})
				.catch(function () {});
		});

		document.querySelectorAll('[data-cb-live-bids]').forEach(function (target) {
			request('/courierbid/v1/public/live-bids')
				.then(function (body) {
					var rows = (body && body.data) || [];
					if (!rows.length) {
						return;
					}
					clear(target);
					rows.slice(0, 3).forEach(function (row, index) {
						var item = document.createElement('div');
						var left = document.createElement('div');
						var right = document.createElement('div');
						var courier = document.createElement('strong');
						var meta = document.createElement('span');
						var amount = document.createElement('strong');
						var eta = document.createElement('span');
						item.className = 'cb-mini-bid' + (index === 0 ? ' cb-mini-bid--best' : '');
						courier.textContent = 'Verified courier ' + (index + 1) + (index === 0 ? ' - Best value' : '');
						meta.textContent = [row.rating ? row.rating + ' rating' : '', row.vehicle || 'Courier vehicle'].filter(Boolean).join(' - ');
						amount.textContent = row.amount || 'Quote';
						eta.textContent = row.eta || 'ETA pending';
						left.appendChild(courier);
						left.appendChild(meta);
						right.appendChild(amount);
						right.appendChild(eta);
						item.appendChild(left);
						item.appendChild(right);
						target.appendChild(item);
					});
				})
				.catch(function () {});
		});
	}

	function initQuoteForms() {
		document.querySelectorAll('[data-cb-quote-form]').forEach(function (form) {
			form.addEventListener('submit', function (event) {
				event.preventDefault();
				var status = form.querySelector('[data-cb-quote-status]') || document.getElementById(form.getAttribute('aria-describedby') || '');
				var button = form.querySelector('button[type="submit"]');
				var data = Object.fromEntries(new FormData(form).entries());
				var pickup = form.querySelector('[name="pickup_postcode"]');
				var delivery = form.querySelector('[name="delivery_postcode"]');
				var pickupValue = (data.pickup_postcode || '').trim();
				var deliveryValue = (data.delivery_postcode || '').trim();

				if (pickup) {
					pickup.setAttribute('aria-invalid', pickupValue ? 'false' : 'true');
				}
				if (delivery) {
					delivery.setAttribute('aria-invalid', deliveryValue ? 'false' : 'true');
				}
				if (!pickupValue || !deliveryValue) {
					setState(status, 'error', 'Enter both pickup and delivery postcodes to check likely bid ranges.');
					return;
				}

				setState(status, 'warning', 'Checking likely bid range...');
				if (button) {
					button.disabled = true;
				}

				request('/courierbid/v1/public/quote', {
					method: 'POST',
					body: JSON.stringify(data)
				})
					.then(function (body) {
						var quote = (body && body.data) || {};
						setState(status, 'success', quote.message || 'Quote estimate ready. Create an account to post the job.');
					})
					.catch(function (error) {
						setState(status, 'error', error.message || 'Could not estimate this route yet.');
					})
					.finally(function () {
						if (button) {
							button.disabled = false;
						}
					});
			});
		});
	}

	function initThemeImages() {
		var images = config.images || {};
		document.querySelectorAll('[data-cb-theme-image]').forEach(function (node) {
			var key = node.getAttribute('data-cb-theme-image');
			if (!key || !images[key]) {
				return;
			}
			node.style.backgroundImage = 'url("' + images[key] + '")';
			node.style.backgroundSize = 'cover';
			node.style.backgroundPosition = 'center';
			node.classList.add('has-theme-image');
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		initLivePanels();
		initCustomerJobForms();
		initCourierBidForms();
		initRestActions();
		initPublicData();
		initQuoteForms();
		initThemeImages();
	});
}());
