/* Runs synchronously in <head>; no cookies, backend preference or inline script. */
(function () {
	'use strict';
	var preference;
	try { preference = localStorage.getItem('tracker.theme'); } catch (error) { /* Storage can be unavailable. */ }
	var dark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
	document.documentElement.dataset.theme = preference === 'light' || preference === 'dark' ? preference : (dark ? 'dark' : 'light');
}());
