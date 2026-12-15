<?php

declare(strict_types=1);

/**
 * This file is part of XOOPS Helpers.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org/)
 * @license   MIT (https://opensource.org/license/mit)
 * @author    XOOPS Development Team
 */

// Audit the entire checkout even when invoked from a subdirectory.
if (!chdir(dirname(__DIR__))) {
    exit(1);
}
$git = proc_open(['git', 'ls-files', '-z', '--', ':(icase)*.php'], [1 => ['pipe', 'w']], $pipes);
if (!is_resource($git)) {
    exit(1);
}
$paths = stream_get_contents($pipes[1]);
fclose($pipes[1]);
if (proc_close($git) !== 0 || $paths === false || !str_ends_with($paths, "\0")) {
    fwrite(STDERR, "Could not list tracked PHP files.\n");
    exit(1);
}

$files = explode("\0", substr($paths, 0, -1));
$errors = [];
$gpl = '(?:GNU\s+)?(?:[AL]?GPL|(?:Lesser\s+|Affero\s+)?General\s+Public\s+License)';
$version = '[-,\h]*(?:version\h*|v)?\d+(?:\.\d+)?(?:[-\h]+or[-\h]+later|-only|\+)?';
$licenseUrl = '\(?https?://(?:www\.)?gnu\.org/licenses/\S+\)?';
// Standard GPL grants can wrap anywhere, including inside the license name.
$redistribution = '(?:This\s+(?:program|library|software|file)\s+is\s+free\s+software[;:]\s+)?'
    . 'you\s+can\s+redistribute\s+it\s+and/or\s+modify\s+it\s+under';
$grant = '(?:License\h*:|(?:This (?:file|program|software) is )?(?:licensed|distributed) under|' . $redistribution . ')';

foreach ($files as $file) {
    $source = file_get_contents($file);
    if ($source === false) {
        $errors[] = "$file is unreadable";
        continue;
    }

    // Some test classes put their notice after the namespace and imports.
    // Only comments count, so example strings cannot satisfy the header check.
    $header = null;
    $comments = '';
    foreach (PhpToken::tokenize($source) as $token) {
        if ($token->is([T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM, T_FUNCTION])) {
            $header ??= '';
        }
        if ($token->is(T_DOC_COMMENT)) {
            $header ??= $token->text;
        }
        if ($token->is([T_COMMENT, T_DOC_COMMENT])) {
            // Strip comment markers so declarations can be matched at the start of a line.
            $comments .= preg_replace(['~\*/$~', '~^\h*(?://+|#|/?\*+)\h*~m'], '', $token->text) . "\n";
        }
    }

    foreach ([
        'copyright' => '2000-2026 XOOPS Project (https://xoops.org/)',
        'license' => 'MIT (https://opensource.org/license/mit)',
    ] as $tag => $notice) {
        $pattern = '/^\h*\*\h+@' . $tag . '\h+' . preg_quote($notice, '/') . '\h*\r?$/m';
        if (!preg_match($pattern, $header ?? '') || preg_match_all('/^\h*@' . $tag . '\b/im', $comments) !== 1) {
            $errors[] = "$file needs exactly one @$tag $notice in its first docblock";
        }
    }

    // A standalone license name or grant is a notice. Prose may discuss other licenses.
    if (
        preg_match('/^\h*SPDX-License-Identifier\h*:(?!\h*MIT\h*\r?$)/im', $comments)
        || preg_match('~^\h*' . $grant . '\s*(?:the\s+(?:terms\s+of\s+the\s+)?)?' . $gpl . '(?:\b|v?\d)~im', $comments)
        || preg_match('~^\h*' . $gpl . '(?:' . $version . ')?\h*(?:' . $licenseUrl . ')?\.?\h*\r?$~im', $comments)
    ) {
        $errors[] = "$file contains an obsolete or conflicting license notice";
    }
}

if ($errors !== []) {
    fwrite(STDERR, implode("\n", $errors) . "\n");
    exit(1);
}

printf("Verified XOOPS Project and MIT notices in %d tracked PHP files.\n", count($files));
