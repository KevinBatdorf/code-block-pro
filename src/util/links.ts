import { decodeEntities } from '@wordpress/html-entities';

// wp_allowed_protocols() without feed, which can wrap another URL (feed:javascript:…).
const allowedProtocols = [
	'http',
	'https',
	'ftp',
	'ftps',
	'mailto',
	'news',
	'irc',
	'irc6',
	'ircs',
	'gopher',
	'nntp',
	'telnet',
	'mms',
	'rtsp',
	'sms',
	'svn',
	'tel',
	'fax',
	'xmpp',
	'webcal',
	'urn',
];

export const isSafeLink = (link: string) => {
	// Browsers decode entities, which the block serializer keeps, and drop tabs and newlines.
	const url = decodeEntities(link).replace(/[\t\n\r]/g, '');
	// biome-ignore lint/suspicious/noControlCharactersInRegex: browsers also skip leading control characters
	const scheme = /^[\x00-\x20]*([a-z][a-z0-9+.-]*):/i.exec(url)?.[1];
	return !scheme || allowedProtocols.includes(scheme.toLowerCase());
};
