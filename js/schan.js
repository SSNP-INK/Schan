var newRepliesCount = 0;
var newRepliesNotice = [];
var originalTitle = "";
var blinkTitle = false;

function getCookie(cname) {
    var name = cname + "=";
    var decodedCookie = decodeURIComponent(document.cookie);
    var ca = decodedCookie.split(';');
    for (var i = 0; i < ca.length; i++) {
        var c = ca[i];
        while (c.charAt(0) == ' ') {
            c = c.substring(1);
        }
        if (c.indexOf(name) == 0) {
            return c.substring(name.length, c.length);
        }
    }
    return "";
}

// Absolute URL of the Schan install root, derived from the current page.
//   /imgb/b/res/1.html  ->  /imgb
//   /imgb/b/1.html      ->  /imgb
//   /imgb/imgboard.php  ->  /imgb
function installRoot() {
    var path = window.location.pathname;

    // If the path ends with imgboard.php or any .php file, strip the filename.
    if (/\.php$/i.test(path)) {
        return path.replace(/\/[^\/]+$/, '');
    }

    // Match /<something>/<board>/(res/<file>|<file>)? and keep the leading part.
    var m = path.match(/^(.*?)\/[a-z0-9_-]+\/(?:res\/)?[^\/]*$/i);
    if (m) {
        return m[1];
    }

    // Fallback: strip trailing filename, then trailing segment.
    return path.replace(/\/[^\/]*$/, '').replace(/\/[^\/]*$/, '');
}

function currentBoardSlug() {
    return (typeof currentBoard !== 'undefined' && currentBoard) ? currentBoard : '';
}

// Styles are handled by schanSetStyle() in the page header (see templates/header.html) and the Options window.
// This used to switch the style a second time through a cookie, which fought with it, so it only hands over now.
function setStylesheet(style) {
    if (window.schanSetStyle) {
        window.schanSetStyle(style, true);
    }
}

function reloadCAPTCHA() {
    $("#captcha").val("").focus();
    $("#captchaimage").attr("src", $("#captchaimage").attr("src") + "#new")

    return false;
}

function quotePost(postID) {
    $("#message").val($("#message").val() + '>>' + postID + "\n").focus();

    return false;
}

function expandFile(e, id) {
    if (e == undefined || e.which == undefined || e.which == 1) {
        if ($("#thumbfile" + id).attr('expanded') != 'true') {
            $("#thumbfile" + id).attr('expanded', 'true');
            $("#file" + id).html(decodeURIComponent($("#expand" + id).text())).css("visibility", "hidden");
            setTimeout(function (id) {
                return function () {
                    $("#thumbfile" + id).hide();
                    $("#file" + id).css("visibility", "visible").show();
                }
            }(id), 100);
        } else {
            $("#file" + id).hide().html('');
            $("#thumbfile" + id).show().attr('expanded', 'false').scrollintoview();
        }

        return false;
    }

    return true;
}

/* Thread too big: the triangle on a truncated post / omitted replies fetches
   the thread page once and splices in the missing message or replies here. */
(function () {
	var cache = {};
	var CLOSED = '\u25B6', OPEN = '\u25BC';

	function loadThread(href) {
		if (!cache[href]) {
			var p = fetch(href).then(function (r) {
				if (!r.ok) { throw new Error('HTTP ' + r.status); }
				return r.text();
			}).then(function (t) { return new DOMParser().parseFromString(t, 'text/html'); });
			p.catch(function () { delete cache[href]; });
			cache[href] = p;
		}
		return cache[href];
	}

	function setExpanded(span, on) {
		span.classList.toggle('expanded', on);
		span.setAttribute('data-expanded', on ? '1' : '0');
		span.setAttribute('data-loading', '0');
		var btn = span.querySelector('.thread-too-big-toggle');
		if (btn) {
			btn.textContent = on ? OPEN : CLOSED;
			btn.setAttribute('aria-expanded', on ? 'true' : 'false');
			btn.title = on ? 'Collapse' : 'Expand';
			btn.disabled = false;
		}
	}

	function isExpanded(span) { return span.classList.contains('expanded'); }

	// thread-page links are relative to res/, this page is at the board root:
	// resolve them against the fetched URL, and drop scripts / quote onclicks
	function fixLinks(node, baseUrl) {
		var all = [];
		if (node.nodeType === 1) {
			all.push(node);
			var found = node.querySelectorAll('[href],[src]');
			for (var i = 0; i < found.length; i++) { all.push(found[i]); }
		}
		for (var j = 0; j < all.length; j++) {
			var el = all[j];
			var attrs = ['href', 'src'];
			for (var k = 0; k < attrs.length; k++) {
				var v = el.getAttribute(attrs[k]);
				if (!v || /^(?:[a-z][a-z0-9+.-]*:|\/\/|#)/i.test(v)) { continue; }
				try { el.setAttribute(attrs[k], new URL(v, baseUrl).href); } catch (e) {}
			}
			if (el.classList && el.classList.contains('post_no') && (el.getAttribute('onclick') || '').indexOf('quotePost') !== -1) {
				el.removeAttribute('onclick');
			}
		}
		if (node.querySelectorAll) {
			var scripts = node.querySelectorAll('script');
			for (var s = 0; s < scripts.length; s++) {
				if (scripts[s].parentNode) { scripts[s].parentNode.removeChild(scripts[s]); }
			}
		}
		return node;
	}

	function importNode(src, baseUrl) {
		return fixLinks(document.importNode(src, true), baseUrl);
	}

	function expandPost(span, doc, baseUrl) {
		var msg = span.closest('.message');
		var srcPost = doc.getElementById('post' + span.getAttribute('data-post'));
		var srcMsg = srcPost && srcPost.querySelector('.message');
		if (!msg || !srcMsg) { return false; }
		if (!span._orig) { span._orig = msg.innerHTML; }
		var nodes = [];
		for (var i = 0; i < srcMsg.childNodes.length; i++) { nodes.push(importNode(srcMsg.childNodes[i], baseUrl)); }
		msg.innerHTML = '';
		for (var j = 0; j < nodes.length; j++) { msg.appendChild(nodes[j]); }
		msg.appendChild(document.createElement('br'));
		msg.appendChild(span);
		setExpanded(span, true);
		return true;
	}

	function collapsePost(span) {
		if (!span._orig) { return; }
		var msg = span.closest('.message');
		if (!msg) { return; }
		msg.innerHTML = span._orig;
		// the saved HTML was captured with the button in its loading state; reset it
		var restored = msg.querySelector('.omittedposts');
		if (restored) {
			restored.classList.remove('expanded');
			restored.removeAttribute('data-expanded');
			restored.setAttribute('data-loading', '0');
			var btn = restored.querySelector('.thread-too-big-toggle');
			if (btn) {
				btn.textContent = CLOSED;
				btn.setAttribute('aria-expanded', 'false');
				btn.disabled = false;
				btn.removeAttribute('disabled');
				btn.title = 'Expand';
			}
		}
	}

	// truncated-post spans in the same thread (the OP above, preview replies below)
	function truncatedInThread(span) {
		var out = [], k, spans, i;
		for (k = span.previousElementSibling; k && k.nodeName !== 'HR' && !k.classList.contains('op'); k = k.previousElementSibling) {}
		if (k && k.classList.contains('op')) {
			spans = k.querySelectorAll('.omittedposts[data-kind="post"]');
			for (i = 0; i < spans.length; i++) { out.push(spans[i]); }
		}
		for (k = span.nextElementSibling; k && k.nodeName !== 'HR' && !k.classList.contains('op'); k = k.nextElementSibling) {
			spans = k.querySelectorAll('.omittedposts[data-kind="post"]');
			for (i = 0; i < spans.length; i++) { out.push(spans[i]); }
		}
		return out;
	}

	function expandReplies(span, doc, baseUrl) {
		if (!span.parentNode) { return false; }
		if (span._origOmitted === undefined) { span._origOmitted = span.getAttribute('data-omitted') || '0'; }
		var src = doc.querySelectorAll('#posts > .reply[id^="post"]');
		if (!src.length) { src = doc.querySelectorAll('#posts .reply[id^="post"]'); }
		var inserted = [], anchor = span, i;
		for (i = 0; i < src.length; i++) {
			if (document.getElementById(src[i].id)) { continue; }
			var node = importNode(src[i], baseUrl);
			span.parentNode.insertBefore(node, anchor.nextSibling);
			anchor = node;
			inserted.push(node);
		}
		span._inserted = inserted;
		span.setAttribute('data-omitted', '0');
		setExpanded(span, true);
		span._autoPosts = [];
		var trunc = truncatedInThread(span);
		for (i = 0; i < trunc.length; i++) {
			if (!isExpanded(trunc[i]) && trunc[i].getAttribute('data-href') === span.getAttribute('data-href') && expandPost(trunc[i], doc, baseUrl)) {
				span._autoPosts.push(trunc[i]);
			}
		}
		document.dispatchEvent(new CustomEvent('schan:updated'));
		return true;
	}

	function collapseReplies(span) {
		var auto = span._autoPosts || [], inserted = span._inserted || [], i;
		for (i = auto.length - 1; i >= 0; i--) {
			if (isExpanded(auto[i])) { collapsePost(auto[i]); }
		}
		span._autoPosts = null;
		for (i = 0; i < inserted.length; i++) {
			if (inserted[i].parentNode) { inserted[i].parentNode.removeChild(inserted[i]); }
		}
		span._inserted = null;
		if (span._origOmitted !== undefined) { span.setAttribute('data-omitted', span._origOmitted); }
		setExpanded(span, false);
		document.dispatchEvent(new CustomEvent('schan:updated'));
	}

	// a liveupdate tick would swap expanded posts back out, so pause it while
	// anything is expanded (schanTooBigExpanded also drops an in-flight tick)
	function syncLiveUpdate() {
		var any = !!document.querySelector('.omittedposts.expanded');
		window.schanTooBigExpanded = any;
		if (!window.schanLiveUpdate) { return; }
		if (any) {
			if (window.__tooBigWasAuto === undefined) { window.__tooBigWasAuto = window.schanLiveUpdate.isAuto(); }
			window.schanLiveUpdate.auto(false);
		} else if (window.__tooBigWasAuto !== undefined) {
			var was = window.__tooBigWasAuto;
			window.__tooBigWasAuto = undefined;
			window.schanLiveUpdate.auto(was);
		}
	}

	function toggle(span) {
		if (span.getAttribute('data-loading') === '1') { return; }
		if (isExpanded(span)) {
			if (span.getAttribute('data-kind') === 'post') { collapsePost(span); } else { collapseReplies(span); }
			syncLiveUpdate();
			return;
		}
		var href = span.getAttribute('data-href');
		if (!href) { return; }
		var btn = span.querySelector('.thread-too-big-toggle');
		if (btn) { btn.disabled = true; btn.textContent = '\u2026'; }
		span.setAttribute('data-loading', '1');
		var baseUrl = href;
		try { baseUrl = new URL(href, window.location.href).href; } catch (e) {}
		loadThread(href).then(function (doc) {
			var ok = span.getAttribute('data-kind') === 'post' ? expandPost(span, doc, baseUrl) : expandReplies(span, doc, baseUrl);
			syncLiveUpdate();
			if (!ok) {
				setExpanded(span, false);
				if (window.schanNotify) { window.schanNotify('Could not load the full thread.'); }
			}
		}, function () {
			setExpanded(span, false);
			syncLiveUpdate();
			if (window.schanNotify) { window.schanNotify('Could not load the full thread.'); }
		});
	}

	// pages built before this marker existed have a plain omitted/truncated span
	// with no button or data attributes; recover them from the surrounding post
	// instead (the staff panel keeps its deliberate plain spans)
	function legacyInfo(span) {
		var postEl = span.closest('.post[id^="post"]');
		if (postEl && span.closest('.message')) {
			var pid = postEl.id.replace('post', ''), threadId = pid, href = null;
			var reflink = postEl.querySelector('.reflink a[href*="res/"], .reflink a.post_no');
			if (reflink) {
				var rh = reflink.getAttribute('href') || '';
				if (/res\/\d+\.html$/.test(rh.split('#')[0])) { threadId = /res\/(\d+)\.html$/.exec(rh.split('#')[0])[1]; href = rh.split('#')[0]; }
			}
			return { kind: 'post', post: pid, thread: threadId, omitted: '0', href: href || 'res/' + threadId + '.html' };
		}
		var k = span.previousElementSibling;
		while (k && !k.classList.contains('op')) { k = k.previousElementSibling; }
		if (!k) { return null; }
		var tid = k.id.replace('post', ''), href2 = 'res/' + tid + '.html';
		var boardTag = k.querySelector('.boardtag a');
		if (boardTag && boardTag.getAttribute('href')) { href2 = boardTag.getAttribute('href').replace(/\/?$/, '/') + 'res/' + tid + '.html'; }
		var om = /(\d+)/.exec(span.textContent || '');
		return { kind: 'replies', post: tid, thread: tid, omitted: om ? om[1] : '0', href: href2 };
	}

	function upgradeLegacySpans() {
		if (/mod\.php/.test(window.location.pathname)) { return; }
		var spans = document.querySelectorAll('.omittedposts');
		for (var i = 0; i < spans.length; i++) {
			var span = spans[i];
			if (span.querySelector('.thread-too-big-toggle') || span.getAttribute('data-href')) { continue; }
			var info = legacyInfo(span);
			if (!info) { continue; }
			span.setAttribute('data-kind', info.kind);
			span.setAttribute('data-thread', info.thread);
			span.setAttribute('data-post', info.post);
			span.setAttribute('data-omitted', info.omitted);
			span.setAttribute('data-href', info.href);
			span.classList.add('thread-too-big');
			var btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'thread-too-big-toggle';
			btn.setAttribute('aria-expanded', 'false');
			btn.title = 'Expand';
			btn.textContent = CLOSED;
			span.innerHTML = '';
			span.appendChild(btn);
			span.appendChild(document.createTextNode(' Thread too big'));
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', upgradeLegacySpans);
	} else { upgradeLegacySpans(); }
	document.addEventListener('schan:updated', upgradeLegacySpans);

	document.addEventListener('click', function (e) {
		var btn = e.target.closest && e.target.closest('.thread-too-big-toggle');
		if (!btn || btn.disabled) { return; }
		var span = btn.closest('.omittedposts');
		if (!span || !span.getAttribute('data-href')) { return; }
		e.preventDefault();
		toggle(span);
	});
})();

function updateTitle() {
    if (originalTitle == "") {
        originalTitle = document.title;
    }

    if (!blinkTitle) {
        document.title = originalTitle;
        return;
    }

    if (document.title == originalTitle) {
        document.title = "(" + newRepliesCount + " new)";
    } else {
        document.title = originalTitle;
    }

    setTimeout(updateTitle, 1000);
}

function autoRefresh() {
    var url = installRoot() + "/imgboard.php?board=" + encodeURIComponent(currentBoardSlug()) +
              "&posts=" + autoRefreshThreadID +
              "&since=" + autoRefreshPostID;
    $.ajax(url)
        .done(function (d) {
            try {
                data = JSON.parse(d);
            } catch (e) {
                console.log("Failed to auto-refresh thread: " + e);
                return;
            }

            if (Object.keys(data).length == 0) {
                return
            }

            posts = $("#posts");

            if (newRepliesNotice.length > 0) {
                if (!newRepliesNotice.is(":visible")) {
                    newRepliesNotice.appendTo(posts);
                    newRepliesNotice.show();
                }
            } else {
                newRepliesNotice = $("<div>", {
                    "id": "newreplies"
                });
                newRepliesNotice.text('New');
                posts.append(newRepliesNotice);
            }

            Object.keys(data).forEach(function (key) {
                posts.append(data[key]);

                setPostAttributes('#post' + key, true);

                autoRefreshPostID = key;
                newRepliesCount++;
            });

            if (!document.hasFocus() && !blinkTitle) {
                blinkTitle = true;
                updateTitle();
            }
        })
        .fail(function () {
            console.log("Failed to auto-refresh thread.");
        })
        .always(function () {
            setTimeout(autoRefresh, autoRefreshDelay * 1000);
        });
}

window.addEventListener('DOMContentLoaded', function (e) {
    var newpostpassword = $("#newpostpassword");
    if (newpostpassword) {
        newpostpassword.change(function () {
            var newpostpassword = $("#newpostpassword");
            if (newpostpassword) {
                var expiration_date = new Date();
                expiration_date.setFullYear(expiration_date.getFullYear() + 7);
                document.cookie = "schan_password=" + encodeURIComponent(newpostpassword.val()) + "; path=/; expires=" + expiration_date.toGMTString();
            }
        });
    }

    var password = getCookie("schan_password");
    if (password && password != "") {
        if (newpostpassword) {
            newpostpassword.val(password);
        }

        var deletepostpassword = $("#deletepostpassword");
        if (deletepostpassword) {
            deletepostpassword.val(password);
        }
    }

    if (window.location.hash) {
        if (window.location.hash.match(/^#q[0-9]+$/i) !== null) {
            var quotePostID = window.location.hash.match(/^#q[0-9]+$/i)[0].substr(2);
            if (quotePostID != '') {
                quotePost(quotePostID);
            }
        }
    }

    if (typeof autoRefreshDelay !== 'undefined' && typeof autoRefreshPostID !== 'undefined' && typeof autoRefreshThreadID !== 'undefined') {
        setTimeout(autoRefresh, autoRefreshDelay * 1000);
    }
});

$(window).focus(function () {
    newRepliesCount = 0;
    blinkTitle = false;
});

$(window).blur(function () {
    if (newRepliesNotice.length == 0) {
        return;
    }

    newRepliesCount = 0;
    newRepliesNotice.hide();
});

$(document).ready(function () {
    setPostAttributes(document, false);
});

// AJAX posting: the form no longer navigates to imgboard.php. The submit button locks and counts
// 1% -> 100% while the post uploads, then the browser lands on / refreshes the thread.
$(document).on('submit', 'form[name="postform"]', function (e) {
    var form = this;
    if (!window.FormData || !window.XMLHttpRequest || !('upload' in new XMLHttpRequest())) {
        return; // very old browser: normal submit
    }
    if (form.getAttribute('data-posting') === '1') {
        e.preventDefault();
        return;
    }
    e.preventDefault();

    var $btns = $(form).find('input[type="submit"], button[type="submit"]');
    var originals = [];
    $btns.each(function () {
        originals.push(this.value);
    });

    function setBtn(text) {
        $btns.each(function () {
            this.value = text;
        });
    }

    function unlock() {
        form.removeAttribute('data-posting');
        $btns.each(function (i) {
            this.disabled = false;
            this.value = originals[i];
        });
    }

    form.setAttribute('data-posting', '1');
    $btns.prop('disabled', true);
    setBtn('1%');

    var xhr = new XMLHttpRequest();
    xhr.open('POST', form.action);
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

    xhr.upload.onprogress = function (ev) {
        if (!ev.lengthComputable) {
            return;
        }
        var pct = Math.floor(ev.loaded / ev.total * 100);
        setBtn(Math.min(99, Math.max(1, pct)) + '%');
    };

    xhr.onerror = function () {
        unlock();
        alert('Post failed: could not reach the server.');
    };

    xhr.onload = function () {
        var doc = new DOMParser().parseFromString(xhr.responseText, 'text/html');
        var meta = doc.querySelector('meta[http-equiv="refresh" i]');
        var m = meta ? (meta.getAttribute('content') || '').match(/url=(.*)$/i) : null;

        if (xhr.status >= 400 || !m) {
            // an error page from imgboard.php (flood, banned, bad captcha, ...): show its text and let them retry
            var errEl = doc.getElementById('schanErrMsg');
            var msg = $.trim((errEl ? errEl.textContent : (doc.body ? doc.body.textContent : '')).replace(/Click here to go back/i, '').replace(/\s+/g, ' '));
            unlock();
            alert(msg || 'Post failed.');
            return;
        }

        setBtn('100%');

        var target = new URL(m[1].trim(), form.action);
        var samePage = target.origin + target.pathname + target.search === window.location.origin + window.location.pathname + window.location.search;
        if (samePage) {
            history.replaceState(null, '', target.href);
            window.location.reload();
        } else {
            window.location.href = target.href;
        }
    };

    xhr.send(new FormData(form));
});

var mouseX;
var mouseY;
$(document).mousemove( function(e) {
    mouseX = e.pageX;
    mouseY = e.pageY;
});

function linkBoardSlug(link) {
    // on the overboard, currentBoard is the overboard itself (not a real board), so use the board the link points at
    var board = currentBoardSlug();
    var over = (typeof overboardSlug !== 'undefined') ? overboardSlug : '';
    if (!over || board !== over) {
        return board;
    }
    var m = ($(link).attr('href') || '').match(/\/([a-z0-9_-]+)\/res\/[0-9]+\.html/i);
    if (m && m[1].toLowerCase() !== over) {
        return m[1].toLowerCase();
    }
    var tag = $(link).closest('.op, .reply, td.reply, div.thread').find('.boardtag a').first();
    if (tag.length) {
        var tm = (tag.attr('href') || '').match(/\/([a-z0-9_-]+)\/?$/i);
        if (tm) {
            return tm[1].toLowerCase();
        }
    }
    return board;
}

var downloaded_posts = [];
function setPostAttributes(element, autorefresh) {
    var res_param = window.location.href.includes('/res/') ? 'res&' : '';
    $('a', element).each(function () {
        var linkBoard = linkBoardSlug(this);
        var base_url = installRoot() + '/imgboard.php?board=' + encodeURIComponent(linkBoard) + '&' + res_param + 'preview=';
        var m = null;
        if ($(this).attr('href')) {
            m = $(this).attr('href').match(/.*\/[0-9]+?#([0-9]+)/i);
        }
        if (m == null && $(this).attr('href')) {
            m = $(this).attr('href').match(/\#([0-9]+)/i);
        }
        if (m == null) {
            return;
        }

        if ($(this).html() == 'No.') {
            $(element).attr('postID', m[1]).attr('postLink', $(this).attr('href')).addClass('post');
        } else if ($(this).attr('refID') == undefined) {
            var m2 = $(this).html().match(/^\&gt\;\&gt\;[0-9]+/i);
            if (m2 == null) {
                return;
            }

            if (enablebacklinks && autorefresh) {
                backlinks = $('#backlinks' + m[1]);
                if (backlinks) {
                    if (backlinks.html() == '') {
                        backlinks.append('&nbsp;');
                    } else {
                        backlinks.append(', ');
                    }
                    backlinks.append('<a href="' + $(element).attr('postLink') + '">&gt;&gt;' + $(element).attr('postID') + '<a>');
                    setPostAttributes(backlinks, false);
                }
            }

            $(this).attr('refID', m[1]).attr('refBoard', linkBoard);
            $(this).hover(function (e) {
                var preview = document.getElementById('ref' + $(this).attr('refID'));
                var refBoard = $(this).attr('refBoard');
                if (!preview) {
                    var preview = document.createElement('div');
                    preview.id = 'ref' + $(this).attr('refID');
                    preview.style.position = 'absolute';
                    preview.style.textAlign = 'left';

                    $(preview).attr('refID', $(this).attr('refID'));

                    var refpost = $('#post' + $(this).attr('refID'));

                    var refid = $(this).attr('refID');
                    if (downloaded_posts[refBoard + ':' + refid]) {
                        preview.className = 'hoverpost';
                        $(preview).html(downloaded_posts[refBoard + ':' + refid]);
                        if ($(preview).find('div:first').hasClass('reply')) {
                            $(preview).addClass('reply');
                        }
                    } else if (refBoard === currentBoardSlug() && refpost.html() && refpost.html() != undefined) {
                        preview.className = 'hoverpost';
                        $(preview).html(refpost.html());
                        if (refpost.prop("tagName").toLowerCase() == 'td') {
                            $(preview).addClass('reply');
                        }
                    } else {
                        extraclasses = '';
                        if ($(this).hasClass('refreply')) {
                            extraclasses = ' reply';
                        }
                        $(preview).html('<div class="hoverpost' + extraclasses + '" style="padding: 14px;">Loading...</div>');
                        $(preview).fadeIn(125);
                        $.ajax({
                            url: base_url + $(this).attr('refID'),
                            success: function (response) {
                                var refid = $(preview).attr('refID');
                                downloaded_posts[refBoard + ':' + refid] = response;
                                preview.className = 'hoverpost';
                                $(preview).html(response);
                                if ($(preview).find('div:first').hasClass('reply')) {
                                    $(preview).addClass('reply');
                                }
                            },
                            dataType: 'html'
                        });
                    }

                    $(document.body).append(preview);
                }
                $(preview).css('left', mouseX+14).css('top', mouseY+7);
            }, function (e) {
                $('#ref' + $(this).attr('refID')).remove();
            });
        }
    });
}

/*
 * jQuery scrollintoview() plugin and :scrollable selector filter
 *
 * Version 1.8 (14 Jul 2011)
 * Requires jQuery 1.4 or newer
 *
 * Copyright (c) 2011 Robert Koritnik
 * Licensed under the terms of the MIT license
 * http://www.opensource.org/licenses/mit-license.php
 */
(function (f) {
    var c = {
        vertical: {x: false, y: true},
        horizontal: {x: true, y: false},
        both: {x: true, y: true},
        x: {x: true, y: false},
        y: {x: false, y: true}
    };
    var b = {duration: "fast", direction: "both"};
    var e = /^(?:html)$/i;
    var g = function (k, j) {
        j = j || (document.defaultView && document.defaultView.getComputedStyle ? document.defaultView.getComputedStyle(k, null) : k.currentStyle);
        var i = document.defaultView && document.defaultView.getComputedStyle ? true : false;
        var h = {
            top: (parseFloat(i ? j.borderTopWidth : f.css(k, "borderTopWidth")) || 0),
            left: (parseFloat(i ? j.borderLeftWidth : f.css(k, "borderLeftWidth")) || 0),
            bottom: (parseFloat(i ? j.borderBottomWidth : f.css(k, "borderBottomWidth")) || 0),
            right: (parseFloat(i ? j.borderRightWidth : f.css(k, "borderRightWidth")) || 0)
        };
        return {
            top: h.top,
            left: h.left,
            bottom: h.bottom,
            right: h.right,
            vertical: h.top + h.bottom,
            horizontal: h.left + h.right
        }
    };
    var d = function (h) {
        var j = f(window);
        var i = e.test(h[0].nodeName);
        return {
            border: i ? {top: 0, left: 0, bottom: 0, right: 0} : g(h[0]),
            scroll: {top: (i ? j : h).scrollTop(), left: (i ? j : h).scrollLeft()},
            scrollbar: {
                right: i ? 0 : h.innerWidth() - h[0].clientWidth,
                bottom: i ? 0 : h.innerHeight() - h[0].clientHeight
            },
            rect: (function () {
                var k = h[0].getBoundingClientRect();
                return {
                    top: i ? 0 : k.top,
                    left: i ? 0 : k.left,
                    bottom: i ? h[0].clientHeight : k.bottom,
                    right: i ? h[0].clientWidth : k.right
                }
            })()
        }
    };
    f.fn.extend({
        scrollintoview: function (j) {
            j = f.extend({}, b, j);
            j.direction = c[typeof (j.direction) === "string" && j.direction.toLowerCase()] || c.both;
            var n = "";
            if (j.direction.x === true) {
                n = "horizontal"
            }
            if (j.direction.y === true) {
                n = n ? "both" : "vertical"
            }
            var l = this.eq(0);
            var i = l.closest(":scrollable(" + n + ")");
            if (i.length > 0) {
                i = i.eq(0);
                var m = {e: d(l), s: d(i)};
                var h = {
                    top: m.e.rect.top - (m.s.rect.top + m.s.border.top),
                    bottom: m.s.rect.bottom - m.s.border.bottom - m.s.scrollbar.bottom - m.e.rect.bottom,
                    left: m.e.rect.left - (m.s.rect.left + m.s.border.left),
                    right: m.s.rect.right - m.s.border.right - m.s.scrollbar.right - m.e.rect.right
                };
                var k = {};
                if (j.direction.y === true) {
                    if (h.top < 0) {
                        k.scrollTop = m.s.scroll.top + h.top
                    } else {
                        if (h.top > 0 && h.bottom < 0) {
                            k.scrollTop = m.s.scroll.top + Math.min(h.top, -h.bottom)
                        }
                    }
                }
                if (j.direction.x === true) {
                    if (h.left < 0) {
                        k.scrollLeft = m.s.scroll.left + h.left
                    } else {
                        if (h.left > 0 && h.right < 0) {
                            k.scrollLeft = m.s.scroll.left + Math.min(h.left, -h.right)
                        }
                    }
                }
                if (!f.isEmptyObject(k)) {
                    if (e.test(i[0].nodeName)) {
                        i = f("html,body")
                    }
                    i.animate(k, j.duration).eq(0).queue(function (o) {
                        f.isFunction(j.complete) && j.complete.call(i[0]);
                        o()
                    })
                } else {
                    f.isFunction(j.complete) && j.complete.call(i[0])
                }
            }
            return this
        }
    });
    var a = {auto: true, scroll: true, visible: false, hidden: false};
    f.extend(f.expr[":"], {
        scrollable: function (k, i, n, h) {
            var m = c[typeof (n[3]) === "string" && n[3].toLowerCase()] || c.both;
            var l = (document.defaultView && document.defaultView.getComputedStyle ? document.defaultView.getComputedStyle(k, null) : k.currentStyle);
            var o = {
                x: a[l.overflowX.toLowerCase()] || false,
                y: a[l.overflowY.toLowerCase()] || false,
                isRoot: e.test(k.nodeName)
            };
            if (!o.x && !o.y && !o.isRoot) {
                return false
            }
            var j = {
                height: {scroll: k.scrollHeight, client: k.clientHeight},
                width: {scroll: k.scrollWidth, client: k.clientWidth},
                scrollableX: function () {
                    return (o.x || o.isRoot) && this.width.scroll > this.width.client
                },
                scrollableY: function () {
                    return (o.y || o.isRoot) && this.height.scroll > this.height.client
                }
            };
            return m.y && j.scrollableY() || m.x && j.scrollableX()
        }
    })
})(jQuery);

/*
 * Post behaviour for Schan. Works on the markup the board already outputs and re-applies itself
 * when posts are added (live update / thread update), so nothing here depends on the server rebuilding pages.
 *
 *   - hide posts (remembered in this browser)
 *   - post times as <time>: server time, your local time, or "5 minutes ago"   (Options window)
 *   - [Catalog] [Bottom] [Expand all images] above the posts, [Return] [Catalog] [Top] [Update] [Auto] below
 */
(function () {
	'use strict';
	if (window.schanEnhanced) { return; }
	window.schanEnhanced = true;

	var D = document;
	var DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
	var DATE_RE = /(\d{2})\/(\d{2})\/(\d{2})\((\S{2,6})\)(\d{2}):(\d{2}):(\d{2})/;

	function store(key, val) {
		try {
			if (val === undefined) { return localStorage.getItem(key); }
			if (val === null) { localStorage.removeItem(key); } else { localStorage.setItem(key, val); }
		} catch (e) {}
		return null;
	}
	function pad(n) { return (n < 10 ? '0' : '') + n; }
	function el(tag, cls, text) {
		var n = D.createElement(tag);
		if (cls) { n.className = cls; }
		if (text !== undefined) { n.textContent = text; }
		return n;
	}
	function isThread() { return /\/res\/\d+\.html$/.test(location.pathname); }
	function isCatalog() { return /catalog\.html$/.test(location.pathname); }

	/* ---------------------------------------------------------------- post times */

	function timeMode() {
		var m = store('schan_timefmt');
		return (m === 'server' || m === 'relative' || m === 'local') ? m : 'local';
	}

	function relative(ts) {
		var s = Math.max(0, Math.round((Date.now() - ts) / 1000)), n;
		if (s < 10) { return 'Just now'; }
		if (s < 60) { return s + ' seconds ago'; }
		n = Math.floor(s / 60);
		if (n < 60) { return n + ' minute' + (n === 1 ? '' : 's') + ' ago'; }
		n = Math.floor(n / 60);
		if (n < 24) { return n + ' hour' + (n === 1 ? '' : 's') + ' ago'; }
		n = Math.floor(n / 24);
		if (n < 30) { return n + ' day' + (n === 1 ? '' : 's') + ' ago'; }
		if (n < 365) { n = Math.floor(n / 30); return n + ' month' + (n === 1 ? '' : 's') + ' ago'; }
		n = Math.floor(n / 365);
		return n + ' year' + (n === 1 ? '' : 's') + ' ago';
	}

	function renderTime(t) {
		var ts = parseInt(t.getAttribute('data-ts'), 10);
		if (!ts) { return; }
		var mode = timeMode(), d = new Date(ts), orig = t.getAttribute('data-orig') || '';
		if (mode === 'server') {
			t.textContent = orig;
			t.removeAttribute('title');
		} else if (mode === 'relative') {
			t.textContent = relative(ts);
			t.title = d.toLocaleString();
		} else {
			t.textContent = pad(d.getMonth() + 1) + '/' + pad(d.getDate()) + '/' + String(d.getFullYear()).slice(-2)
				+ ' (' + DAYS[d.getDay()] + ') ' + pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds());
			t.title = orig + ' (server time)';
		}
	}

	function renderTimes() {
		var all = D.querySelectorAll('time[data-ts]');
		for (var i = 0; i < all.length; i++) { renderTime(all[i]); }
	}

	function enhanceTime(intro) {
		var label = intro.querySelector('label');
		if (!label || label.querySelector('time')) { return; }
		var tz = (typeof schanServerTZ === 'number') ? schanServerTZ : 0;
		for (var n = label.firstChild; n; n = n.nextSibling) {
			if (n.nodeType !== 3) { continue; }
			var m = DATE_RE.exec(n.nodeValue);
			if (!m) { continue; }
			var ts = Date.UTC(2000 + parseInt(m[1], 10), parseInt(m[2], 10) - 1, parseInt(m[3], 10),
				parseInt(m[5], 10), parseInt(m[6], 10), parseInt(m[7], 10)) - tz * 1000;
			if (isNaN(ts)) { return; }
			var after = n.splitText(m.index + m[0].length);
			n.nodeValue = n.nodeValue.slice(0, m.index);
			var t = D.createElement('time');
			t.setAttribute('datetime', new Date(ts).toISOString());
			t.setAttribute('data-ts', String(ts));
			t.setAttribute('data-orig', m[0]);
			t.textContent = m[0];
			label.insertBefore(t, after);
			renderTime(t);
			return;
		}
	}

	/* ---------------------------------------------------------------- hidden posts */

	function boardOf(post) {
		var tag = post.querySelector('.boardtag a');
		if (tag) {
			var m = (tag.getAttribute('href') || '').match(/\/([a-z0-9_-]+)\/?$/i);
			if (m) { return m[1].toLowerCase(); }
		}
		return (typeof currentBoard !== 'undefined' && currentBoard) ? currentBoard : '';
	}
	function postId(post) { return (post.id || '').replace(/^post/, ''); }
	function hideKey(post) { return boardOf(post) + ':' + postId(post); }

	function hiddenSet() {
		try { return JSON.parse(store('schan_hideposts') || '{}') || {}; } catch (e) { return {}; }
	}
	function saveHidden(o) { store('schan_hideposts', JSON.stringify(o)); }

	function setHidden(post, hide) {
		var o = hiddenSet(), k = hideKey(post);
		if (hide) { o[k] = 1; } else { delete o[k]; }
		saveHidden(o);
		post.classList.toggle('schan-post-hidden', hide);
	}

	/* ---------------------------------------------------------------- post menu */

	var menu = null, menuPost = null;

	function closeMenu() {
		if (menu && menu.parentNode) { menu.parentNode.removeChild(menu); }
		menu = menuPost = null;
	}

	function colors() {
		var probe = D.querySelector('div.reply:not(.schan-pv), td.reply'), bg = probe ? getComputedStyle(probe).backgroundColor : '';
		if (!bg || bg === 'transparent' || /,\s*0\)$/.test(bg)) { bg = getComputedStyle(D.body).backgroundColor; }
		if (!bg || bg === 'transparent' || /,\s*0\)$/.test(bg)) { bg = '#fff'; }
		return { bg: bg, fg: getComputedStyle(D.body).color };
	}

	function menuItem(text, fn) {
		var li = el('li'), a = el('a', '', text);
		a.href = '#';
		a.addEventListener('click', function (e) {
			e.preventDefault();
			var p = menuPost;
			closeMenu();
			fn(p);
		});
		li.appendChild(a);
		return li;
	}

	function copyText(text) {
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(text).catch(function () {});
			return;
		}
		var ta = el('textarea');
		ta.value = text;
		ta.style.cssText = 'position:fixed;left:-999px;top:0;';
		D.body.appendChild(ta);
		ta.select();
		try { D.execCommand('copy'); } catch (e) {}
		D.body.removeChild(ta);
	}

	function openMenu(btn, post) {
		var same = menuPost === post;
		closeMenu();
		if (same) { return; }
		menuPost = post;
		menu = el('ul', 'schan-post-menu');
		var c = colors();
		menu.style.background = c.bg;
		menu.style.color = c.fg;

		var isOp = post.classList.contains('op');
		if (isOp) {
			var tt = post.querySelector('.threadtoggle a');
			if (tt) { menu.appendChild(menuItem('Hide thread', function () { tt.click(); })); }
		} else {
			var hidden = post.classList.contains('schan-post-hidden');
			menu.appendChild(menuItem(hidden ? 'Show post' : 'Hide post', function (p) { setHidden(p, !hidden); }));
		}

		var report = post.querySelector('.reflink a[href*="report="]');
		if (report) {
			menu.appendChild(menuItem('Report', function () { window.open(report.getAttribute('href'), '_blank'); }));
		}

		var id = postId(post), cb = post.querySelector('input[type="checkbox"][name="delete[]"]');
		if (cb) {
			menu.appendChild(menuItem('Delete post', function () {
				cb.checked = true;
				paUpdate(cb);
				var pw = D.getElementById('deletepostpassword');
				if (pw) {
					if (!pa) { pw.scrollIntoView({ block: 'center' }); }
					pw.focus();
				}
			}));
		}

		menu.appendChild(menuItem('Copy link', function () {
			copyText(location.origin + location.pathname + location.search + '#' + id);
		}));
		var quote = post.querySelector('.reflink a[href*="#q"]');
		if (quote && D.getElementById('message')) {
			menu.appendChild(menuItem('Quote post', function () { quote.click(); }));
		}

		D.body.appendChild(menu);
		var r = btn.getBoundingClientRect(), vw = D.documentElement.clientWidth, vh = window.innerHeight;
		var left = Math.min(r.left, Math.max(0, vw - menu.offsetWidth - 4));
		var top = r.bottom + 2;
		if (top + menu.offsetHeight > vh - 4) { top = Math.max(4, r.top - menu.offsetHeight - 2); }
		menu.style.left = left + 'px';
		menu.style.top = top + 'px';
	}

	function enhanceMenu(post) {
		// the per-post triangle menu is gone, the only button is the thread collapse one on OPs (see header.html)
		return;
	}

	/* ---------------------------------------------------------------- expand all images */

	var expandedAll = false;

	function imageThumbs() {
		var out = [], nodes = D.querySelectorAll('[id^="thumbfile"]');
		for (var i = 0; i < nodes.length; i++) {
			var id = nodes[i].id.slice(9), src = D.getElementById('expand' + id);
			if (!src || !D.getElementById('file' + id)) { continue; }
			var html = src.textContent || '';
			try { html = decodeURIComponent(html); } catch (e) {}
			if (/<img[ >]/i.test(html) && !/<(video|object)[ >]/i.test(html)) { out.push(id); }
		}
		return out;
	}

	function setExpandAll(on, link) {
		var ids = imageThumbs();
		for (var i = 0; i < ids.length; i++) {
			var full = D.getElementById('file' + ids[i]);
			var open = full && full.style.display !== 'none' && full.style.display !== '';
			if (on !== open && window.expandFile) { window.expandFile(null, ids[i]); }
		}
		expandedAll = on;
		var links = D.querySelectorAll('.schan-expandall');
		for (var j = 0; j < links.length; j++) { links[j].textContent = on ? 'Collapse all images' : 'Expand all images'; }
		if (link) { link.textContent = on ? 'Collapse all images' : 'Expand all images'; }
	}

	/* ---------------------------------------------------------------- nav links */

	function baseURL() {
		return location.pathname.replace(/res\/\d+\.html$/, '').replace(/(catalog|index|\d+)\.html$/, '');
	}

	function navLink(text, href, fn) {
		var a = el('a', '', text);
		a.href = href || '#';
		if (fn) {
			a.addEventListener('click', function (e) { e.preventDefault(); fn(a); });
		}
		return a;
	}

	function bracket(parent, node) {
		parent.appendChild(D.createTextNode('['));
		parent.appendChild(node);
		parent.appendChild(D.createTextNode('] '));
	}

	function buildNav(bottom) {
		var box = el('div', 'schan-nav ' + (bottom ? 'schan-nav-bottom' : 'schan-nav-top'));
		var base = baseURL(), thread = isThread(), catalog = isCatalog();

		// every button shows once: the board bar already has Catalog, the top of a thread already has Return,
		// the page links already have Catalog. So the top row has Bottom and Expand, the bottom row has Top
		var jump = function () {
			if (bottom) {
				bracket(box, navLink('Top', '#', function () { window.scrollTo(0, 0); }));
			} else {
				bracket(box, navLink('Bottom', '#', function () { window.scrollTo(0, D.documentElement.scrollHeight); }));
			}
		};
		var expandBtn = function () {
			var x = navLink('Expand all images', '#', function (a) { setExpandAll(!expandedAll, a); });
			x.className = 'schan-expandall';
			x.textContent = expandedAll ? 'Collapse all images' : 'Expand all images';
			bracket(box, x);
		};

		if (bottom && thread) {
			bracket(box, navLink('Return', base));
			bracket(box, navLink('Catalog', base + 'catalog.html'));
		}
		jump();
		if (!bottom && !catalog) { expandBtn(); }

		if (bottom && thread && window.schanLiveUpdate) {
			bracket(box, navLink('Update', '#', function () { window.schanLiveUpdate.now(); }));
			var lab = el('label', 'schan-auto'), cb = D.createElement('input');
			cb.type = 'checkbox';
			cb.checked = window.schanLiveUpdate.isAuto();
			cb.addEventListener('change', function () {
				window.schanLiveUpdate.auto(cb.checked);
				store('schan_autoupdate', cb.checked ? '1' : '0');
			});
			lab.appendChild(cb);
			lab.appendChild(D.createTextNode(' Auto update'));
			box.appendChild(lab);
			if (store('schan_autoupdate') === '0') {
				cb.checked = false;
				window.schanLiveUpdate.auto(false);
			}
		}
		return box;
	}

	function addNav() {
		var form = D.getElementById('delform');
		if (!form || D.querySelector('.schan-nav')) { return; }
		var topNav = buildNav(false), bottomNav = buildNav(true);
		form.parentNode.insertBefore(topNav, form);
		form.parentNode.insertBefore(bottomNav, form.nextSibling);
	}

	/* ---------------------------------------------------------------- wiring */

	function enhancePost(post) {
		var intro = post.querySelector('p.intro');
		if (!intro) { return; }
		enhanceMenu(post);
		enhanceTime(intro);
		if (!post.hasAttribute('data-vc')) {
			post.setAttribute('data-vc', '1');
			if (hiddenSet()[hideKey(post)] && !post.classList.contains('op')) {
				post.classList.add('schan-post-hidden');
			}
		}
	}

	function enhanceAll(root) {
		var posts = (root || D).querySelectorAll('#posts .post[id^="post"], #posts div.op, #posts div.reply[id^="post"]');
		for (var i = 0; i < posts.length; i++) { enhancePost(posts[i]); }
	}

	/* ---------------------------------------------------------------- delete / report box next to the ticked post */
	// the delete form at the bottom of the page (table.userdelete) is hidden and shown as a small box next to the
	// post whose checkbox was ticked. It is still the same form: same password field, same Delete button, so
	// nothing changes on the server. Report opens the report page of the post the box is next to.
	var pa = null, paForm = null, paAnchor = null, paReport = null;

	function paSetup() {
		paForm = D.getElementById('delform');
		if (!paForm) { return; }
		pa = paForm.querySelector('table.userdelete:not(.opmod)');
		if (!pa) { return; }

		var st = D.createElement('style');
		st.textContent = '.schan-pa{position:static;display:none;float:none;margin:0;white-space:nowrap;text-align:left;padding:0;border:0;box-shadow:none;background:none !important}'
			+ '.schan-pa.on{display:table}';
		D.head.appendChild(st);

		var prev = pa.previousElementSibling;
		if (prev && prev.tagName === 'HR') { prev.style.display = 'none'; }
		pa.classList.add('schan-pa');

		var del = pa.querySelector('input[name="deletepost"]');
		if (del) {
			paReport = D.createElement('input');
			paReport.type = 'button';
			paReport.value = 'Report';
			paReport.style.display = 'none';
			paReport.addEventListener('click', function () {
				var href = paReport.getAttribute('data-href');
				if (href) { window.open(href, '_blank'); }
			});
			del.parentNode.insertBefore(paReport, del.nextSibling);
			del.parentNode.insertBefore(D.createTextNode('\u00a0'), paReport);
		}

		paForm.addEventListener('change', function (e) {
			var t = e.target;
			if (t && t.name === 'delete[]') { paUpdate(t); }
		});
		D.addEventListener('schan:updated', function () { paUpdate(); });
		window.addEventListener('resize', function () { paUpdate(); });
	}

	function paUpdate(prefer) {
		if (!pa) { return; }
		var checked = paForm.querySelectorAll('input[type="checkbox"][name="delete[]"]:checked');
		if (!checked.length) {
			pa.classList.remove('on');
			paAnchor = null;
			return;
		}
		var cb;
		if (prefer && prefer.checked) { cb = prefer; }
		else if (paAnchor && paAnchor.checked && paForm.contains(paAnchor)) { cb = paAnchor; }
		else { cb = checked[checked.length - 1]; }
		paAnchor = cb;

		var post = cb.closest ? (cb.closest('.post') || cb.parentNode) : cb.parentNode;

		if (paReport) {
			var rl = post.querySelector('.reflink a[href*="report="]');
			if (rl) {
				paReport.setAttribute('data-href', rl.getAttribute('href'));
				paReport.style.display = '';
			} else {
				paReport.style.display = 'none';
			}
		}

		// put the prompt in the flow right under the ticked post's header line, so it always sits
		// directly next to that thread instead of floating somewhere over the page
		var intro = cb.closest ? cb.closest('p.intro') : null;
		if (intro && intro.parentNode) {
			if (pa.previousSibling !== intro) { intro.parentNode.insertBefore(pa, intro.nextSibling); }
		} else if (post && pa.parentNode !== post) {
			post.insertBefore(pa, post.firstChild);
		}
		pa.classList.add('on');
	}

	window.schanPostActions = { update: paUpdate };

	function init() {
		paSetup();
		enhanceAll();
		addNav();

		var box = D.getElementById('posts');
		if (box && window.MutationObserver) {
			var timer = null;
			new MutationObserver(function () {
				clearTimeout(timer);
				timer = setTimeout(function () { enhanceAll(); }, 30);
			}).observe(box, { childList: true, subtree: true });
		}
		D.addEventListener('schan:updated', function () { enhanceAll(); });

		D.addEventListener('click', function (e) {
			if (menu && !(e.target.closest && e.target.closest('.schan-post-menu'))) { closeMenu(); }
		});
		D.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeMenu(); } });
		window.addEventListener('scroll', closeMenu, { passive: true });
		window.addEventListener('resize', closeMenu);

		setInterval(function () { if (timeMode() === 'relative') { renderTimes(); } }, 30000);
	}

	window.schanApi = { renderTimes: renderTimes, enhance: enhanceAll };

	if (D.readyState === 'loading') { D.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
