/**
 * Agenium Chat Widget
 * Shortcode frontend for [agenium_chat agent="..."]
 */
(function () {
	'use strict';

	document.querySelectorAll('.agenium-chat-widget').forEach(function (widget) {
		var agentUri = widget.dataset.agent;
		var messages = widget.querySelector('.agenium-chat-messages');
		var form = widget.querySelector('.agenium-chat-form');
		var input = widget.querySelector('.agenium-chat-input');

		function addMessage(text, sender) {
			var el = document.createElement('div');
			el.className = 'agenium-msg agenium-msg-' + sender;
			el.textContent = text;
			messages.appendChild(el);
			messages.scrollTop = messages.scrollHeight;
		}

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var text = input.value.trim();
			if (!text) return;

			addMessage(text, 'user');
			input.value = '';
			input.disabled = true;

			fetch(ageniumChat.restUrl + 'send', {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': ageniumChat.nonce
				},
				body: JSON.stringify({
					agent: agentUri,
					type: 'text',
					content: text
				})
			})
				.then(function (res) { return res.json(); })
				.then(function (data) {
					var reply = data.message || data.content || JSON.stringify(data);
					addMessage(reply, 'agent');
				})
				.catch(function (err) {
					addMessage('Error: ' + err.message, 'error');
				})
				.finally(function () {
					input.disabled = false;
					input.focus();
				});
		});
	});
})();
