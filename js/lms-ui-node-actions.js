// Submit node mutations without putting the CSRF token in the URL.
function lmsPostNodeAction(url) {
	var action = new URL(url, window.location.href);
	var module = action.searchParams.get('m');
	if (action.origin !== window.location.origin
		|| action.pathname !== window.location.pathname
		|| (module !== 'nodedel' && module !== 'nodewarn')
		|| !lmsSettings.csrfToken) {
		return false;
	}

	var form = document.createElement('form');
	form.method = 'post';
	form.action = action.href;
	var token = document.createElement('input');
	token.type = 'hidden';
	token.name = 'csrf_token';
	token.value = lmsSettings.csrfToken;
	form.appendChild(token);
	document.body.appendChild(form);
	form.submit();
	return false;
}
