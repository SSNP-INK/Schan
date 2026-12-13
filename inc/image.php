<?php
if (!defined('SCHAN_BOARD')) {
	die('');
}

// thumbnails
//
//   thumbnailDimensions()      thumb size for a post
//   createThumbnail()          GD / ImageMagick / ffmpeg thumb of an image
//   fastimagecopyresampled()   resize helper for createThumbnail()
//   videoDimensions(), videoDuration(), ffmpegThumbnail()   ffmpeg / ffprobe helpers
//   addVideoOverlay()          play button (video_overlay.png) on a thumb
//   createPostThumbnail()      builds the right thumb for an upload, attachFile() calls it
//
// thumbs go in <board>/thumb/, older ones in the shared static/thumb/ are still found
//   thumbWritePath()         where a thumb is written: <board>/thumb/<name>
//   thumbPath()              where it's found: <board>/thumb/<name>, else static/thumb/<name>
//   thumbURL()               thumb address for pages
//   thumbExisting()          path of a valid thumb already on disk, else '' (createPostThumbnail reuses it)
//   staticThumbPath() / staticThumbURL()   site-wide images in static/thumb/ (spoiler, pending, deleted, sticky, lock, play button)
//   boardOverridePath()      board's own copy of an image (pending.png, spoiler.png, video_overlay.png,
//                            placeholder icons) or '' if it has none
//   boardPendingImageHTML()  "media pending approval" image for a board
//   boardSpoilerImage()      spoiler image for a board

// <board>/thumb/<name>
function thumbDir($board = null) {
	if ($board === null) {
		$board = current_board();
	}
	return ($board === '' ? '' : $board . '/') . 'thumb/';
}

function thumbEnsureDir($board = null) {
	$dir = thumbDir($board);
	if (!is_dir($dir)) {
		@mkdir($dir, 0755, true);
	}
}

function thumbWritePath($name, $board = null) {
	return thumbDir($board) . basename($name);
}

function thumbLegacyDir() {
	return SCHAN_ROOT_DIR . '/static/thumb/';
}

function thumbLegacyURLDir() {
	return 'static/thumb/';
}

// site-wide images (spoiler.png, pending.png, deleted.png, sticky.gif, lock.png, video_overlay.png) live in
// static/thumb/. A copy left in the install root by an older version is still used if static/thumb/ lacks it
// full path of the image, or where it would be if it is missing
function staticThumbPath($name) {
	$name = basename($name);
	$own = thumbLegacyDir() . $name;
	if (is_file($own)) {
		return $own;
	}
	$old = SCHAN_ROOT_DIR . '/' . $name;
	return is_file($old) ? $old : $own;
}

// page address of the image
function staticThumbURL($name) {
	$name = basename($name);
	$path = staticThumbPath($name);
	$dir = (strpos($path, thumbLegacyDir()) === 0) ? thumbLegacyURLDir() : '';
	// ?v=<file time>: replace the image and the new one is fetched at once instead of the browser's old copy
	$v = is_file($path) ? @filemtime($path) : 0;
	return installRootURL() . '/' . $dir . rawurlencode($name) . ($v ? '?v=' . $v : '');
}

function thumbPath($board, $name) {
	$own = thumbWritePath($name, $board);
	if (is_file($own)) {
		return $own;
	}
	$old = thumbLegacyDir() . basename($name);
	return is_file($old) ? $old : $own;
}

function thumbURL($name, $file_prefix, $board = null) {
	if ($board === null) {
		// board comes from the page prefix (<root>/<board>/), else current board
		$root = installRootURL() . '/';
		$board = (strpos($file_prefix, $root) === 0) ? trim(substr($file_prefix, strlen($root)), '/') : current_board();
	}
	if (!is_file(thumbWritePath($name, $board)) && is_file(thumbLegacyDir() . basename($name))) {
		return installRootURL() . '/' . thumbLegacyURLDir() . basename($name);
	}
	return $file_prefix . 'thumb/' . $name;
}

function thumbExisting($board, $name, $is_image = true) {
	$path = thumbPath($board, $name);
	if (!is_file($path)) {
		return '';
	}
	if (!$is_image) {
		return filesize($path) > 0 ? $path : '';
	}
	$info = @getimagesize($path);
	return ($info && $info[0] > 0 && $info[1] > 0) ? $path : '';
}

// per-board image overrides
// a board can keep its own copy of these next to its index.html (like <board>/thumb/)
// each is checked separately, missing or unreadable ones fall back to the site image, no errors
//   pending.png        instead of media waiting for approval
//   spoiler.png        instead of a spoilered thumb
//   video_overlay.png  play button on video thumbs (new thumbs only)
//   <placeholder>      copy of a placeholder from $schan_uploads, by file name (e.g. swf.png)

// full path of the board's own copy of an image, '' if it has none or it isn't a valid image
function boardOverridePath($board, $name) {
	if ($board === '' || $board === null || $name === '') {
		return '';
	}
	$path = SCHAN_ROOT_DIR . '/' . basename($board) . '/' . basename($name);
	if (!is_file($path)) {
		return '';
	}
	$info = @getimagesize($path);
	return ($info && $info[0] > 0 && $info[1] > 0) ? $path : '';
}

// url of the board's own copy, '' if none
function boardOverrideURL($board, $name) {
	$path = boardOverridePath($board, $name);
	if ($path === '') {
		return '';
	}
	return installRootURL() . '/' . rawurlencode(basename($board)) . '/' . rawurlencode(basename($name)) . '?v=' . filemtime($path);
}

// width/height of the board's image, scaled down to fit $max_w x $max_h (never enlarged)
function boardOverrideSize($path, $max_w, $max_h) {
	$info = @getimagesize($path);
	if (!$info || $info[0] <= 0 || $info[1] <= 0) {
		return array(0, 0);
	}
	$scale = min($max_w / $info[0], $max_h / $info[1], 1);
	return array(max(1, (int)round($info[0] * $scale)), max(1, (int)round($info[1] * $scale)));
}

function boardPendingImagePath($board) {
	return boardOverridePath($board, 'pending.png');
}

function boardPendingImageHTML($board, $max_w = 150, $max_h = 150) {
	$path = boardPendingImagePath($board);
	if ($path !== '') {
		list($w, $h) = boardOverrideSize($path, $max_w, $max_h);
		if ($w > 0) {
			return '<img src="' . htmlentities(boardOverrideURL($board, 'pending.png'), ENT_QUOTES) . '" alt="' . htmlentities(__('Media pending approval'), ENT_QUOTES) . '" class="thumb" width="' . $w . '" height="' . $h . '">';
		}
	}
	return function_exists('pendingImageHTML') ? pendingImageHTML($max_w, $max_h) : '';
}

// spoiler image, returns array(src, size attributes)
// board's spoiler.png if it has one, else the site's
function boardSpoilerImage($board, $post) {
	$path = boardOverridePath($board, 'spoiler.png');
	if ($path !== '') {
		list($max_w, $max_h) = thumbnailDimensions($post);
		list($w, $h) = boardOverrideSize($path, $max_w, $max_h);
		if ($w > 0) {
			return array(boardOverrideURL($board, 'spoiler.png'), ' width="' . $w . '" height="' . $h . '"');
		}
	}
	return array(staticThumbURL('spoiler.png'), function_exists('spoilerImgAttrs') ? spoilerImgAttrs() : '');
}

function thumbnailDimensions($post) {
	if ($post['parent'] == SCHAN_NEWTHREAD) {
		$max_width = SCHAN_MAXWOP;
		$max_height = SCHAN_MAXHOP;
	} else {
		$max_width = SCHAN_MAXW;
		$max_height = SCHAN_MAXH;
	}
	return ($post['image_width'] > $max_width || $post['image_height'] > $max_height) ? array($max_width, $max_height) : array($post['image_width'], $post['image_height']);
}

function videoDimensions($file_location) {
	$discard = '';
	$exit_status = 1;
	exec("ffprobe -version", $discard, $exit_status);
	if ($exit_status != 0) {
		fancyDie('FFMPEG is not installed, or the commands ffmpeg and ffprobe are not in the server\'s $PATH.<br>Install FFMPEG, or set SCHAN_THUMBNAIL to \'gd\' or \'imagemagick\'.');
	}

	$dimensions = '';
	$exit_status = 1;
	exec("ffprobe -hide_banner -loglevel error -of csv=p=0 -select_streams v -show_entries stream=width,height " . escapeshellarg($file_location), $dimensions, $exit_status);
	if ($exit_status != 0) {
		return array(0, 0);
	}
	if (is_array($dimensions)) {
		$dimensions = $dimensions[0];
	}
	$split = explode(',', $dimensions);
	if (count($split) != 2) {
		return array(0, 0);
	}
	return array(intval($split[0]), intval($split[1]));
}

function videoDuration($file_location) {
	$discard = '';
	$exit_status = 1;
	exec("ffprobe -version", $discard, $exit_status);
	if ($exit_status != 0) {
		fancyDie('FFMPEG is not installed, or the commands ffmpeg and ffprobe are not in the server\'s $PATH.<br>Install FFMPEG, or set SCHAN_THUMBNAIL to \'gd\' or \'imagemagick\'.');
	}

	$duration = '';
	$exit_status = 1;
	exec("ffprobe -hide_banner -loglevel error -of csv=p=0 -show_entries format=duration " . escapeshellarg($file_location), $duration, $exit_status);
	if ($exit_status != 0) {
		return 0;
	}
	if (is_array($duration)) {
		$duration = $duration[0];
	}
	return floatval($duration);
}

function ffmpegThumbnail($file_location, $thumb_location, $new_w, $new_h) {
	$discard = '';
	$exit_status = 1;
	exec("ffmpeg -version", $discard, $exit_status);
	if ($exit_status != 0) {
		fancyDie('FFMPEG is not installed, or the commands ffmpeg and ffprobe are not in the server\'s $PATH.<br>Install FFMPEG, or set SCHAN_THUMBNAIL to \'gd\' or \'imagemagick\'.');
	}

	$quarter = videoDuration($file_location) / 4;

	$exit_status = 1;
	$quarter = escapeshellarg($quarter);
	$new_w = (int)$new_w;
	$new_h = (int)$new_h;
	exec("ffmpeg -hide_banner -loglevel error -ss $quarter -i " . escapeshellarg($file_location) . " -frames:v 1 -vf scale=w=$new_w:h=$new_h:force_original_aspect_ratio=decrease " . escapeshellarg($thumb_location), $discard, $exit_status);
	if ($exit_status != 0) {
		return false;
	}
}

function createThumbnail($file_location, $thumb_location, $new_w, $new_h, $spoiler) {
	$system = explode(".", $thumb_location);
	$system = array_reverse($system);
	if (SCHAN_THUMBNAIL == 'gd' || (SCHAN_THUMBNAIL == 'ffmpeg' && preg_match("/jpg|jpeg/", $system[0]))) {
		if (preg_match("/jpg|jpeg/", $system[0])) {
			$src_img = imagecreatefromjpeg($file_location);
		} else if (preg_match("/png/", $system[0])) {
			$src_img = imagecreatefrompng($file_location);
		} else if (preg_match("/gif/", $system[0])) {
			$src_img = imagecreatefromgif($file_location);
		} else if (preg_match("/webp/", $system[0])) {
			if (!function_exists('imagecreatefromwebp')) {
				fancyDie('PHP GD was built without WebP support.<br>Install/enable GD with WebP, or set SCHAN_THUMBNAIL to \'imagemagick\'.');
			}
			$src_img = @imagecreatefromwebp($file_location);
		} else {
			return false;
		}

		if (!$src_img) {
			fancyDie(__('Unable to read the uploaded file while creating its thumbnail. A common cause for this is an incorrect extension when the file is actually of a different type.'));
		}

		$old_x = imageSX($src_img);
		$old_y = imageSY($src_img);
		$percent = ($old_x > $old_y) ? ($new_w / $old_x) : ($new_h / $old_y);
		$thumb_w = round($old_x * $percent);
		$thumb_h = round($old_y * $percent);

		$dst_img = imagecreatetruecolor($thumb_w, $thumb_h);
		if (preg_match("/png|gif|webp/", $system[0])) {
			// keep transparency instead of flattening onto the black canvas GD starts with
			if (!imageistruecolor($src_img)) {
				imagepalettetotruecolor($src_img);
			}
			imagealphablending($src_img, false);
			imagesavealpha($src_img, true);
			imagealphablending($dst_img, false);
			imagesavealpha($dst_img, true);
			imagefilledrectangle($dst_img, 0, 0, $thumb_w, $thumb_h, imagecolorallocatealpha($dst_img, 0, 0, 0, 127));
			imagecopyresampled($dst_img, $src_img, 0, 0, 0, 0, $thumb_w, $thumb_h, $old_x, $old_y);
			if (preg_match("/gif/", $system[0])) {
				imagecolortransparent($dst_img, imagecolorallocatealpha($dst_img, 0, 0, 0, 127));
			}
		} else {
			fastimagecopyresampled($dst_img, $src_img, 0, 0, 0, 0, $thumb_w, $thumb_h, $old_x, $old_y);
		}

		if (preg_match("/png/", $system[0])) {
			if (!imagepng($dst_img, $thumb_location)) {
				return false;
			}
		} else if (preg_match("/jpg|jpeg/", $system[0])) {
			if (!imagejpeg($dst_img, $thumb_location, 70)) {
				return false;
			}
		} else if (preg_match("/gif/", $system[0])) {
			if (!imagegif($dst_img, $thumb_location)) {
				return false;
			}
		} else if (preg_match("/webp/", $system[0])) {
			if (!imagewebp($dst_img, $thumb_location, 80)) {
				return false;
			}
		}

		if (PHP_VERSION_ID < 80000) {
			imagedestroy($dst_img);
		}
		if (PHP_VERSION_ID < 80000) {
			imagedestroy($src_img);
		}
	} else if (SCHAN_THUMBNAIL == 'ffmpeg') {
		ffmpegThumbnail($file_location, $thumb_location, $new_w, $new_h);
	} else { // ImageMagick
		$discard = '';

		$exit_status = 1;
		exec("convert -version", $discard, $exit_status);
		if ($exit_status != 0) {
			fancyDie('ImageMagick is not installed, or the convert command is not in the server\'s $PATH.<br>Install ImageMagick, or set SCHAN_THUMBNAIL to \'gd\' or \'ffmpeg\'.');
		}

		$exit_status = 1;
		exec("convert " . escapeshellarg($file_location) . " -auto-orient -thumbnail " . escapeshellarg(((int)$new_w) . "x" . ((int)$new_h)) . " -coalesce -layers OptimizeFrame -depth 4 -type palettealpha " . escapeshellarg($thumb_location), $discard, $exit_status);

		if ($exit_status != 0) {
			return false;
		}
	}

	if (!$spoiler) {
		return true;
	}

	if (preg_match("/jpg|jpeg/", $system[0])) {
		$src_img = imagecreatefromjpeg($thumb_location);
	} else if (preg_match("/png/", $system[0])) {
		$src_img = imagecreatefrompng($thumb_location);
	} else if (preg_match("/gif/", $system[0])) {
		$src_img = imagecreatefromgif($thumb_location);
	} else if (preg_match("/webp/", $system[0]) && function_exists('imagecreatefromwebp')) {
		$src_img = @imagecreatefromwebp($thumb_location);
	} else {
		return true;
	}

	if (!$src_img) {
		fancyDie(__('Unable to read the uploaded file while creating its thumbnail. A common cause for this is an incorrect extension when the file is actually of a different type.'));
	}

	$gaussian = array(array(1.0, 2.0, 1.0), array(2.0, 4.0, 2.0), array(1.0, 2.0, 1.0));
	for ($x = 1; $x <= 149; $x++) {
		imageconvolution($src_img, $gaussian, 16, 0);
	}

	if (preg_match("/png/", $system[0])) {
		if (!imagepng($src_img, $thumb_location)) {
			return false;
		}
	} else if (preg_match("/jpg|jpeg/", $system[0])) {
		if (!imagejpeg($src_img, $thumb_location, 70)) {
			return false;
		}
	} else if (preg_match("/gif/", $system[0])) {
		if (!imagegif($src_img, $thumb_location)) {
			return false;
		}
	} else if (preg_match("/webp/", $system[0])) {
		if (!imagewebp($src_img, $thumb_location, 80)) {
			return false;
		}
	}
	if (PHP_VERSION_ID < 80000) {
		imagedestroy($src_img);
	}
	return true;
}

function fastimagecopyresampled(&$dst_image, &$src_image, $dst_x, $dst_y, $src_x, $src_y, $dst_w, $dst_h, $src_w, $src_h, $quality = 3) {
	// Author: Tim Eckel - Date: 12/17/04 - Project: FreeRingers.net - Freely distributable.
	if (empty($src_image) || empty($dst_image)) {
		return false;
	}

	if ($quality <= 1) {
		$temp = imagecreatetruecolor($dst_w + 1, $dst_h + 1);

		imagecopyresized($temp, $src_image, $dst_x, $dst_y, $src_x, $src_y, $dst_w + 1, $dst_h + 1, $src_w, $src_h);
		imagecopyresized($dst_image, $temp, 0, 0, 0, 0, $dst_w, $dst_h, $dst_w, $dst_h);
		if (PHP_VERSION_ID < 80000) {
			imagedestroy($temp);
		}
	} elseif ($quality < 5 && (($dst_w * $quality) < $src_w || ($dst_h * $quality) < $src_h)) {
		$tmp_w = $dst_w * $quality;
		$tmp_h = $dst_h * $quality;
		$temp = imagecreatetruecolor($tmp_w + 1, $tmp_h + 1);

		imagecopyresized($temp, $src_image, $dst_x * $quality, $dst_y * $quality, $src_x, $src_y, $tmp_w + 1, $tmp_h + 1, $src_w, $src_h);
		imagecopyresampled($dst_image, $temp, 0, 0, 0, 0, $dst_w, $dst_h, $tmp_w, $tmp_h);
		if (PHP_VERSION_ID < 80000) {
			imagedestroy($temp);
		}
	} else {
		imagecopyresampled($dst_image, $src_image, $dst_x, $dst_y, $src_x, $src_y, $dst_w, $dst_h, $src_w, $src_h);
	}

	return true;
}

function addVideoOverlay($thumb_location, $board = '') {
	// board's video_overlay.png, else the site's
	$overlay_file = boardOverridePath($board, 'video_overlay.png');
	if ($overlay_file === '') {
		$overlay_file = staticThumbPath('video_overlay.png');
	}
	if (!file_exists($overlay_file)) {
		return;
	}

	if (SCHAN_THUMBNAIL == 'gd' || SCHAN_THUMBNAIL == 'ffmpeg') {
		if (substr($thumb_location, -4) == ".jpg") {
			$thumbnail = imagecreatefromjpeg($thumb_location);
		} else {
			$thumbnail = imagecreatefrompng($thumb_location);
		}
		list($width, $height, $type, $attr) = getimagesize($thumb_location);

		$overlay_play = imagecreatefrompng($overlay_file);
		imagealphablending($overlay_play, false);
		imagesavealpha($overlay_play, true);
		list($overlay_width, $overlay_height, $overlay_type, $overlay_attr) = getimagesize($overlay_file);

		if (substr($thumb_location, -4) == ".png") {
			imagecolortransparent($thumbnail, imagecolorallocatealpha($thumbnail, 0, 0, 0, 127));
			imagealphablending($thumbnail, true);
			imagesavealpha($thumbnail, true);
		}

		imagecopy($thumbnail, $overlay_play, ($width / 2) - ($overlay_width / 2), ($height / 2) - ($overlay_height / 2), 0, 0, $overlay_width, $overlay_height);

		if (substr($thumb_location, -4) == ".jpg") {
			imagejpeg($thumbnail, $thumb_location);
		} else {
			imagepng($thumbnail, $thumb_location);
		}
	} else { // imagemagick
		$discard = '';
		$exit_status = 1;
		exec("convert " . escapeshellarg($thumb_location) . " " . escapeshellarg($overlay_file) . " -gravity center -composite -quality 75 " . escapeshellarg($thumb_location), $discard, $exit_status);
	}
}

// builds the thumb for an upload and fills in $post['thumb'], ['thumb_width'], ['thumb_height']
// attachFile() calls it once the file is in <board>/src/
//   $file_mime      detected mime type
//   $file_src       path of the stored file
//   $file_name_pre  unique name without extension
//   $board          board slug
// written to <board>/thumb/. a valid thumb with that name already there gets reused, unless it's a spoiler
// only webm / mp4 get the play button. swf thumbs are just the placeholder from $schan_uploads
function createPostThumbnail($post, $file_mime, $file_src, $file_name_pre, $board, $spoiler) {
	global $schan_uploads;

	thumbEnsureDir($board);

	if (isset($schan_uploads[$file_mime][1])) {
		$thumbfile_split = explode('.', $schan_uploads[$file_mime][1]);
		$post['thumb'] = $file_name_pre . 's.' . array_pop($thumbfile_split);
		// board's own placeholder (same file name) wins
		$placeholder = boardOverridePath($board, basename($schan_uploads[$file_mime][1]));
		if ($placeholder === '') {
			// site-wide placeholder lives in static/thumb/ (a bare file name only works from that directory)
			$placeholder = staticThumbPath($schan_uploads[$file_mime][1]);
		}
		if (thumbExisting($board, $post['thumb']) === '' && !copy($placeholder, thumbWritePath($post['thumb'], $board))) {
			@unlink($file_src);
			fancyDie(__('Could not create thumbnail.'));
		}
	} else if ($file_mime == 'image/svg+xml') {
		// GD can't do svg, so the sanitized svg is its own thumb
		$post['thumb'] = $file_name_pre . 's.svg';
		list($thumb_maxwidth, $thumb_maxheight) = thumbnailDimensions($post);
		$scale = min($thumb_maxwidth / $post['image_width'], $thumb_maxheight / $post['image_height'], 1);
		$post['thumb_width'] = max(1, (int)round($post['image_width'] * $scale));
		$post['thumb_height'] = max(1, (int)round($post['image_height'] * $scale));
		if (thumbExisting($board, $post['thumb'], false) === '' && !copy($file_src, thumbWritePath($post['thumb'], $board))) {
			@unlink($file_src);
			fancyDie(__('Could not create thumbnail.'));
		}
	} else if (in_array($file_mime, array('image/jpeg', 'image/pjpeg', 'image/png', 'image/gif', 'image/webp'))) {
		$post['thumb'] = $file_name_pre . 's.' . $schan_uploads[$file_mime][0];
		list($thumb_maxwidth, $thumb_maxheight) = thumbnailDimensions($post);

		$reuse = !$spoiler && thumbExisting($board, $post['thumb']) !== '';
		if (!$reuse && !createThumbnail($file_src, thumbWritePath($post['thumb'], $board), $thumb_maxwidth, $thumb_maxheight, $spoiler)) {
			@unlink($file_src);
			fancyDie(__('Could not create thumbnail.'));
		}
	} else if ($file_mime == 'audio/webm' || $file_mime == 'video/webm' || $file_mime == 'audio/mp4' || $file_mime == 'video/mp4') {
		list($post['image_width'], $post['image_height']) = videoDimensions($file_src);

		if ($post['image_width'] > 0 && $post['image_height'] > 0) {
			list($thumb_maxwidth, $thumb_maxheight) = thumbnailDimensions($post);
			$post['thumb'] = $file_name_pre . 's.jpg';
			$thumb_dest = thumbWritePath($post['thumb'], $board);

			// existing thumb already has the play button, use as is
			$reuse = !$spoiler && thumbExisting($board, $post['thumb']) !== '';
			if (!$reuse) {
				ffmpegThumbnail($file_src, $thumb_dest, $thumb_maxwidth, $thumb_maxheight);
			}

			$thumb_info = @getimagesize(thumbPath($board, $post['thumb']));
			$post['thumb_width'] = $thumb_info ? $thumb_info[0] : 0;
			$post['thumb_height'] = $thumb_info ? $thumb_info[1] : 0;

			if ($post['thumb_width'] <= 0 || $post['thumb_height'] <= 0) {
				@unlink($file_src);
				@unlink($thumb_dest);
				fancyDie(__('Sorry, your video appears to be corrupt.'));
			}

			if (!$reuse) {
				addVideoOverlay($thumb_dest, $board);
			}
		}

		$duration = videoDuration($file_src);
		if ($duration > 0) {
			$mins = floor(round($duration / 1000) / 60);
			$secs = str_pad(floor(round($duration / 1000) % 60), 2, '0', STR_PAD_LEFT);

			$post['file_original'] = "$mins:$secs" . ($post['file_original'] != '' ? (', ' . $post['file_original']) : '');
		}
	}

	if ($post['thumb'] != '' && $file_mime != 'image/svg+xml') {
		$thumb_info = @getimagesize(thumbPath($board, $post['thumb']));
		$post['thumb_width'] = $thumb_info ? $thumb_info[0] : 0;
		$post['thumb_height'] = $thumb_info ? $thumb_info[1] : 0;

		if ($post['thumb_width'] <= 0 || $post['thumb_height'] <= 0) {
			@unlink($file_src);
			@unlink(thumbWritePath($post['thumb'], $board));
			fancyDie(__('Sorry, your video appears to be corrupt.'));
		}
	}

	return $post;
}

// staff post edits (name, subject, "file deleted" marker)

// the db layer only has updatePostMessage(), so edits to a post's name/subject and the "file deleted"
// placeholder live in their own table (<posts>_postedits), applied when a post is drawn
// a NULL column means "not edited"

function postEditsBoard($post = null) {
	if (is_array($post) && isset($post['board']) && $post['board'] !== '') {
		return (string)$post['board'];
	}
	return current_board();
}

function postEditsFor($id, $board = null) {
	if (!isset($GLOBALS['schan_postedits_cache'])) {
		$GLOBALS['schan_postedits_cache'] = array();
	}
	$cache = &$GLOBALS['schan_postedits_cache'];
	$board = ($board === null || $board === '') ? current_board() : (string)$board;
	$key = $board . ':' . intval($id);
	if (!array_key_exists($key, $cache)) {
		$row = storeRow("SELECT `name`, `subject`, `deleted` FROM `" . storeTable('postedits') . "` WHERE `board` = '" . storeEsc($board) . "' AND `post_id` = " . intval($id) . " LIMIT 1");
		$e = array();
		if ($row !== null) {
			if ($row['name'] !== null) {
				$e['name'] = $row['name'];
			}
			if ($row['subject'] !== null) {
				$e['subject'] = $row['subject'];
			}
			if (!empty($row['deleted'])) {
				$e['deleted'] = 1;
			}
		}
		$cache[$key] = $e;
	}
	return $cache[$key];
}

// merge $fields into the post's edits. A null value removes that key
function postEditsSet($id, $fields, $board = null) {
	$board = ($board === null || $board === '') ? current_board() : (string)$board;
	$id = intval($id);
	$t = storeTable('postedits');
	storeEnsure();
	$sets = array();
	foreach (array('name', 'subject') as $k) {
		if (array_key_exists($k, $fields)) {
			$sets[$k] = $fields[$k] === null ? 'NULL' : "'" . storeEsc($fields[$k]) . "'";
		}
	}
	if (array_key_exists('deleted', $fields)) {
		$sets['deleted'] = $fields['deleted'] === null ? 'NULL' : ($fields['deleted'] ? '1' : 'NULL');
	}
	if (empty($sets)) {
		return true;
	}
	$cols = array();
	$vals = array();
	$upd = array();
	foreach ($sets as $k => $v) {
		$cols[] = '`' . $k . '`';
		$vals[] = $v;
		$upd[] = '`' . $k . '` = VALUES(`' . $k . '`)';
	}
	$ok = storeQuery("INSERT INTO `" . $t . "` (`board`, `post_id`, " . implode(', ', $cols) . ") VALUES ('" . storeEsc($board) . "', " . $id . ", " . implode(', ', $vals) . ") ON DUPLICATE KEY UPDATE " . implode(', ', $upd));
	// drop the row once nothing is edited any more
	storeQuery("DELETE FROM `" . $t . "` WHERE `board` = '" . storeEsc($board) . "' AND `post_id` = " . $id . " AND `name` IS NULL AND `subject` IS NULL AND `deleted` IS NULL");
	$GLOBALS['schan_postedits_cache'] = array();
	return (bool)$ok;
}

// returns the post with any staff edits applied (subject, name)
function postEditsApply($post) {
	if (!is_array($post) || !isset($post['id'])) {
		return $post;
	}
	$e = postEditsFor($post['id'], postEditsBoard($post));
	if (empty($e)) {
		return $post;
	}
	if (array_key_exists('subject', $e)) {
		$post['subject'] = $e['subject'];
	}
	if (array_key_exists('name', $e)) {
		$post['name'] = $e['name'];
		if (isset($post['nameblock'])) {
			$new = $e['name'];
			$post['nameblock'] = preg_replace_callback('#(<span class="postername">).*?(</span>)#s', function ($m) use ($new) {
				return $m[1] . $new . $m[2];
			}, $post['nameblock'], 1);
		}
	}
	return $post;
}

function postFileDeletedFor($id, $board = null) {
	$e = postEditsFor($id, $board);
	return !empty($e['deleted']);
}

// the deleted.png placeholder (static/thumb/) shown in place of a file removed with the F button
function deletedPlaceholderHTML($id = 0) {
	$w = 150;
	$h = 150;
	$path = staticThumbPath('deleted.png');
	if (is_file($path)) {
		$size = @getimagesize($path);
		if (is_array($size) && $size[0] > 0 && $size[1] > 0) {
			$scale = min(1, 250 / max($size[0], $size[1]));
			$w = max(1, (int)round($size[0] * $scale));
			$h = max(1, (int)round($size[1] * $scale));
		}
	}
	return '<span class="filesize">' . __('File deleted') . '</span><br><div class="deletedfile"><img src="' . htmlentities(staticThumbURL('deleted.png'), ENT_QUOTES) . '" alt="' . htmlentities(__('File deleted'), ENT_QUOTES) . '" width="' . $w . '" height="' . $h . '" border="0"></div>';
}

/*
 * Spoiler thumbnails.
 *
 * When the Spoiler box is ticked on a file, the post is remembered here and every page
 * shows static/thumb/spoiler.png instead of the real thumbnail. The real thumbnail and file stay on
 * disk (clicking the thumbnail still expands the real file). Staff views show the real one.
 *
 * Which posts are spoilered is kept in the database (<posts>_spoilers, keyed by board + post id).
 */

function spoilerBoardOf($post) {
	return (is_array($post) && isset($post['board']) && $post['board'] !== '') ? $post['board'] : null;
}

function spoilerBoardName($board = null) {
	if ($board === null || $board === '') {
		$board = function_exists('current_board') ? current_board() : '';
	}
	return $board;
}


// post id => 1 for one board (loaded with one query, cached for the request)
function spoilerBoardSet($board = null, $reset = false) {
	static $cache = array();
	$board = spoilerBoardName($board);
	if ($reset) {
		unset($cache[$board]);
	}
	if (!isset($cache[$board])) {
		$cache[$board] = array();
		foreach (storeRows("SELECT `post_id` FROM `" . storeTable('spoilers') . "` WHERE `board` = '" . storeEsc($board) . "'") as $row) {
			$cache[$board][(string)$row['post_id']] = 1;
		}
	}
	return $cache[$board];
}



function spoilerIs($id, $board = null) {
	$set = spoilerBoardSet($board);
	return isset($set[(string)intval($id)]);
}

// Is this post row's file spoilered? (uses the row's own board when it has one)
function spoilerIsPost($post) {
	return is_array($post) && isset($post['id']) && spoilerIs($post['id'], spoilerBoardOf($post));
}

function spoilerSet($id, $board = null) {
	$board = spoilerBoardName($board);
	$ok = (bool)storeExec("INSERT IGNORE INTO `" . storeTable('spoilers') . "` (`board`, `post_id`) VALUES ('" . storeEsc($board) . "', " . intval($id) . ")") || spoilerIs($id, $board);
	spoilerBoardSet($board, true);
	return $ok;
}

function spoilerClear($id, $board = null) {
	$board = spoilerBoardName($board);
	storeExec("DELETE FROM `" . storeTable('spoilers') . "` WHERE `board` = '" . storeEsc($board) . "' AND `post_id` = " . intval($id));
	spoilerBoardSet($board, true);
}

// Positions (0 = first file, 1 = second, ...) of the files whose Spoiler box was ticked
function spoilerRequestedIndexes() {
	$indexes = array();
	if (isset($_POST['spoiler'])) {
		$indexes[] = 0; // old single checkbox
	}
	if (isset($_POST['spoiler_files']) && is_array($_POST['spoiler_files'])) {
		foreach ($_POST['spoiler_files'] as $index) {
			if (is_scalar($index) && ctype_digit((string)$index)) {
				$indexes[] = intval($index);
			}
		}
	}
	return array_values(array_unique($indexes));
}

// Was the Spoiler box ticked for the first (main) file in the posting form?
function spoilerPostRequested() {
	return in_array(0, spoilerRequestedIndexes(), true);
}

// Where spoiler.png is on disk (static/thumb/spoiler.png), '' if it can't be found or read
function spoilerImagePath() {
	static $path = null;
	if ($path === null) {
		$found = staticThumbPath('spoiler.png');
		$path = (is_file($found) && is_readable($found)) ? $found : '';
	}
	return $path;
}

// page address of the spoiler image
function spoilerImageURL() {
	return staticThumbURL('spoiler.png');
}

// The image's own width and height, or array(0, 0) if the file can't be found or read.
function spoilerImageSize() {
	static $size = null;
	if ($size !== null) {
		return $size;
	}
	$size = array(0, 0);
	$path = spoilerImagePath();
	if ($path !== '') {
		$info = @getimagesize($path);
		if ($info && $info[0] > 0 && $info[1] > 0) {
			$size = array((int)$info[0], (int)$info[1]);
		}
	}
	return $size;
}

// width/height attributes for the <img>, always the image's own size. If the size can't be read this is
// empty, so the browser shows the image at its real size instead of a made-up one.
function spoilerImgAttrs() {
	list($w, $h) = spoilerImageSize();
	return ($w > 0 && $h > 0) ? ' width="' . $w . '" height="' . $h . '"' : '';
}

/*
 * multiple files per post (up to SCHAN_MAXFILES, default 4)
 *
 * - the first file stays in the normal post columns so thumbnails, catalog, moderation etc keep working
 * - files 2-4 are described in the database (<posts>_media table, one row per file)
 */

if (!defined('SCHAN_MAXFILES')) {
	define('SCHAN_MAXFILES', 4);
}
// storage: extra files live in the database (<posts>_media), one row per file, keyed by board + post id + position


function mediaKey($board, $id) {
	return $board . ':' . intval($id);
}

function mediaExtrasFor($board, $id, $reset = false) {
	static $cache = array();
	$key = mediaKey($board, $id);
	if ($reset) {
		unset($cache[$key]);
	}
	if (!isset($cache[$key])) {
		$cache[$key] = array();
		$rows = storeRows("SELECT * FROM `" . storeTable('media') . "` WHERE `board` = '" . storeEsc($board) . "' AND `post_id` = " . intval($id) . " ORDER BY `position` ASC");
		foreach ($rows as $r) {
			$cache[$key][] = array(
				'file' => $r['file'], 'orig' => $r['orig'], 'hex' => $r['file_hex'],
				'size' => $r['size_text'], 'w' => (int)$r['w'], 'h' => (int)$r['h'],
				'thumb' => $r['thumb'], 'tw' => (int)$r['tw'], 'th' => (int)$r['th'],
				'spoiler' => (int)$r['spoiler'],
			);
		}
	}
	return $cache[$key];
}

function mediaSaveExtras($board, $id, $records) {
	storeEnsure();
	$table = storeTable('media');
	storeQuery("DELETE FROM `" . $table . "` WHERE `board` = '" . storeEsc($board) . "' AND `post_id` = " . intval($id));
	$ok = true;
	$pos = 0;
	foreach ($records as $r) {
		$pos++;
		$ok = (bool)storeQuery("INSERT INTO `" . $table . "` (`board`, `post_id`, `position`, `file`, `orig`, `file_hex`, `size_text`, `w`, `h`, `thumb`, `tw`, `th`, `spoiler`) VALUES ('" . storeEsc($board) . "', " . intval($id) . ", " . $pos . ", '" . storeEsc(isset($r['file']) ? $r['file'] : '') . "', '" . storeEsc(isset($r['orig']) ? $r['orig'] : '') . "', '" . storeEsc(isset($r['hex']) ? $r['hex'] : '') . "', '" . storeEsc(isset($r['size']) ? $r['size'] : '') . "', " . intval(isset($r['w']) ? $r['w'] : 0) . ", " . intval(isset($r['h']) ? $r['h'] : 0) . ", '" . storeEsc(isset($r['thumb']) ? $r['thumb'] : '') . "', " . intval(isset($r['tw']) ? $r['tw'] : 0) . ", " . intval(isset($r['th']) ? $r['th'] : 0) . ", " . (!empty($r['spoiler']) ? 1 : 0) . ")") && $ok;
	}
	mediaExtrasFor($board, $id, true);
	return $ok;
}

// deletes the extra files of a post and forgets them. Called from deletePostImages()
function mediaDeleteExtras($board, $id) {
	$records = mediaExtrasFor($board, $id);
	if (empty($records)) {
		return;
	}
	foreach ($records as $r) {
		if (!empty($r['file'])) {
			@unlink($board . '/src/' . basename($r['file']));
		}
		if (!empty($r['thumb'])) {
			@unlink($board . '/thumb/' . basename($r['thumb']));
		}
	}
	storeExec("DELETE FROM `" . storeTable('media') . "` WHERE `board` = '" . storeEsc($board) . "' AND `post_id` = " . intval($id));
	mediaExtrasFor($board, $id, true);
}

// posting

// makes $_FILES['file'] the first selected file, returns the rest as an array of single-file arrays
// the form sends all files in one field: <input type="file" name="files[]" multiple>
function mediaCollectUploads() {
	$found = array();
	if (isset($_FILES['file']) && is_array($_FILES['file']) && isset($_FILES['file']['name']) && is_string($_FILES['file']['name']) && $_FILES['file']['name'] !== '') {
		$found[] = $_FILES['file'];
	}
	if (isset($_FILES['files']) && is_array($_FILES['files']) && isset($_FILES['files']['name']) && is_array($_FILES['files']['name'])) {
		foreach (array_keys($_FILES['files']['name']) as $i) {
			$name = $_FILES['files']['name'][$i];
			if (!is_string($name) || $name === '') {
				continue;
			}
			$found[] = array(
				'name' => $name,
				'type' => isset($_FILES['files']['type'][$i]) ? $_FILES['files']['type'][$i] : '',
				'tmp_name' => isset($_FILES['files']['tmp_name'][$i]) ? $_FILES['files']['tmp_name'][$i] : '',
				'error' => isset($_FILES['files']['error'][$i]) ? $_FILES['files']['error'][$i] : UPLOAD_ERR_NO_FILE,
				'size' => isset($_FILES['files']['size'][$i]) ? $_FILES['files']['size'][$i] : 0,
			);
		}
	}
	unset($_FILES['files']);
	if (count($found) > SCHAN_MAXFILES) {
		fancyDie(sprintf(__('You can attach up to %d files.'), SCHAN_MAXFILES));
	}
	if (empty($found)) {
		return array();
	}
	$_FILES['file'] = array_shift($found);
	return $found;
}

function mediaTrackFile($path) {
	if (!isset($GLOBALS['schan_upload_cleanup'])) {
		$GLOBALS['schan_upload_cleanup'] = array();
		$GLOBALS['schan_upload_committed'] = false;
		register_shutdown_function(function () {
			if (empty($GLOBALS['schan_upload_committed'])) {
				foreach ($GLOBALS['schan_upload_cleanup'] as $p) {
					@unlink($p);
				}
			}
		});
	}
	$GLOBALS['schan_upload_cleanup'][] = $path;
}

// called once the post row exists: files are kept from now on
function mediaCommit() {
	$GLOBALS['schan_upload_committed'] = true;
}

function mediaCheckUpload($f) {
	switch ($f['error']) {
		case UPLOAD_ERR_OK:
			return;
		case UPLOAD_ERR_FORM_SIZE:
			fancyDie(sprintf(__('That file is larger than %s.'), SCHAN_MAXKBDESC));
		case UPLOAD_ERR_INI_SIZE:
			fancyDie(sprintf(__('The uploaded file exceeds the upload_max_filesize directive (%s) in php.ini.'), ini_get('upload_max_filesize')));
		case UPLOAD_ERR_PARTIAL:
			fancyDie(__('The uploaded file was only partially uploaded.'));
		default:
			fancyDie(__('Unable to save the uploaded file.'));
	}
}

// validates and stores the extra uploads. Returns an array of records
function mediaAttachExtras($post, $uploads, $spoiler) {
	if (empty($uploads)) {
		return array();
	}
	$board = isset($post['board']) && $post['board'] !== '' ? $post['board'] : current_board();
	$records = array();
	// which files had their Spoiler box ticked (0 = main file, 1 = first extra file, ...)
	$spoiler_flags = function_exists('spoilerRequestedIndexes') ? spoilerRequestedIndexes() : array();
	$position = 0;
	foreach (array_slice($uploads, 0, SCHAN_MAXFILES - 1) as $f) {
		$position++;
		mediaCheckUpload($f);
		$tmp = array(
			'parent' => $post['parent'], 'board' => $board,
			'file' => '', 'file_original' => '', 'file_hex' => '', 'file_size' => 0, 'file_size_formatted' => '',
			'image_width' => 0, 'image_height' => 0, 'thumb' => '', 'thumb_width' => 0, 'thumb_height' => 0,
		);
		$tmp = attachFile($tmp, $f['tmp_name'], $f['name'], true, $spoiler);
		mediaTrackFile($board . '/src/' . $tmp['file']);
		if ($tmp['thumb'] != '') {
			mediaTrackFile($board . '/thumb/' . $tmp['thumb']);
		}
		$records[] = array(
			'file' => $tmp['file'], 'orig' => $tmp['file_original'], 'hex' => $tmp['file_hex'],
			'size' => $tmp['file_size_formatted'], 'w' => (int)$tmp['image_width'], 'h' => (int)$tmp['image_height'],
			'thumb' => $tmp['thumb'], 'tw' => (int)$tmp['thumb_width'], 'th' => (int)$tmp['thumb_height'],
			'spoiler' => in_array($position, $spoiler_flags, true) ? 1 : 0,
		);
	}
	return $records;
}

// rendering

// expand html for an extra file, same kinds as the main file: images, webm/mp4 and swf open in place
function mediaExtraExpandHTML($file, $href, $r, $id, $file_prefix) {
	$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
	$w = SCHAN_EXPANDWIDTH;
	if ($ext === 'webm' || $ext === 'mp4') {
		$dimensions = 'width="500" height="50"';
		if ($r['w'] > 0 && $r['h'] > 0) {
			$dimensions = 'width="' . intval($r['w']) . '" height="' . intval($r['h']) . '"';
		}
		return schanTemplate('post/buildPost_expandhtml', array('dimensions' => $dimensions, 'w' => $w, 'direct_link' => $href));
	}
	if ($ext === 'swf') {
		return schanTemplate('post/buildPost_expandhtml_2', array('direct_link' => $href));
	}
	if (function_exists('isExpandableImageFile') && isExpandableImageFile($file)) {
		return schanTemplate('post/expandhtml_image', array('direct_link' => $href, 'id' => $id, 'prefix' => $file_prefix, 'file' => $file, 'width' => intval($r['w']), 'thumb_width' => intval($r['tw']), 'thumb_height' => intval($r['th']), 'w' => $w));
	}
	return '';
}

function mediaExtrasHTML($post, $file_prefix, $manage = false) {
	$board = isset($post['board']) && $post['board'] !== '' ? $post['board'] : current_board();
	$records = mediaExtrasFor($board, $post['id']);
	if (empty($records)) {
		return '';
	}
	$out = '<div class="extramedia" style="margin:4px 0;">';
	$n = 0;
	foreach ($records as $r) {
		$n++;
		$id = $post['id'] . 'x' . $n; // unique per file, expandFile() works on any id
		$file = basename($r['file']);
		$href = htmlentities($file_prefix . 'src/' . $file, ENT_QUOTES);
		// show the original file name, shortened to "first10chars..." when it is longer than 10 characters
		$shown_name = ($r['orig'] != '') ? $r['orig'] : $file;
		if (function_exists('shortenFilename')) {
			$shown_name = shortenFilename($shown_name, 10);
		}
		$info = htmlentities($shown_name, ENT_QUOTES) . '&ndash;(' . htmlentities($r['size'], ENT_QUOTES);
		if ($r['w'] > 0 && $r['h'] > 0) {
			$info .= ', ' . intval($r['w']) . 'x' . intval($r['h']);
		}
		$info .= ')';
		$download = '';
		if (isExpandableImageFile($file)) {
			$dl_name = ($r['orig'] != '') ? $r['orig'] : $file;
			$download = ' <a href="' . $href . '" download="' . htmlentities(basename($dl_name), ENT_QUOTES) . '" title="' . htmlentities(__('Download'), ENT_QUOTES) . '"><img src="' . htmlentities(staticThumbURL('dawn.png'), ENT_QUOTES) . '" alt="" width="16" height="16" style="vertical-align:middle;border:0;"></a>';
		}

		$expandhtml = mediaExtraExpandHTML($file, $href, $r, $id, $file_prefix);
		$click = ($expandhtml !== '') ? ' onclick="return expandFile(event, \'' . $id . '\');"' : '';
		$link_open = '<a href="' . $href . '" target="_blank"' . $click . '>';

		$out .= '<div class="extrafile" style="display:inline-block;vertical-align:top;margin:0 10px 8px 0;max-width:100%;">'
			. '<span class="filesize fileinfo">' . $link_open . $info . '</a>' . $download . '</span><br>';
		if ($r['thumb'] != '' && $r['tw'] > 0 && $r['th'] > 0) {
			// spoilered files show the spoiler image on public pages; staff ($manage) see the real thumbnail
			$thumb = htmlentities($file_prefix . 'thumb/' . basename($r['thumb']), ENT_QUOTES);
			$dims_attr = ' width="' . intval($r['tw']) . '" height="' . intval($r['th']) . '"';
			$spoil_attr = '';
			if (!empty($r['spoiler']) && !$manage) {
				$thumb = htmlentities(spoilerImageURL(), ENT_QUOTES);
				$dims_attr = function_exists('spoilerImgAttrs') ? spoilerImgAttrs() : ''; // always the image's own size
				$spoil_attr = ' data-spoiler="1"';
			}
			$out .= '<div id="thumbfile' . $id . '">' . $link_open
				. '<img src="' . $thumb . '" class="thumb post-image" alt=""' . $spoil_attr . $dims_attr . '></a></div>';
			if ($expandhtml !== '') {
				$out .= '<div id="expand' . $id . '" style="display: none;">' . rawurlencode($expandhtml) . '</div>'
					. '<div id="file' . $id . '" class="thumb" style="display: none;"></div>';
			}
		}
		$out .= '</div>';
	}
	return $out . '</div>';
}
