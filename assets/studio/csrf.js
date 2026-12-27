// Keep reusable invitation and reset tokens out of subsequent navigation and browser history.
const privateQuery = document.querySelector('meta[name="private-query"]');
if (privateQuery) history.replaceState(null, '', '?' + privateQuery.content);

// Every AJAX request carries the session's CSRF token. Loaded after the csrf-token meta tag.
$.ajaxSetup({ headers: { 'X-CSRF-Token': $('meta[name="csrf-token"]').attr('content') } });
