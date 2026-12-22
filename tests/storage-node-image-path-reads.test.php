<?php
/**
 * Keep image storage roots behind the shared resolver (#3128).
 *
 * PHP version 7.4+
 */


/** Return each recognized read and the source line that owns it. */
function storageRootReads(string $source, bool $isStorageNode = false): array
{
    $code = '';
    $reads = [];
    $lines = explode("\n", $source);
    foreach (token_get_all($source) as $token) {
        if (is_string($token)) {
            $code .= $token;
            continue;
        }
        [$type, $value, $line] = $token;
        if (T_CONSTANT_ENCAPSED_STRING === $type) {
            $literal = substr($value, 1, -1);
            if (preg_match('/\b(?:SELECT|AS)\b|^\s*[,.]|,\s*$/i', $literal)
                && preg_match_all('/\bngm(?:Root|FTP)Path\b/i', $literal, $columns)
            ) {
                foreach ($columns[0] as $column) {
                    $reads[] = [$line, 'SQL ' . $column];
                }
            }
            $field = strtolower($literal);
            $code .= in_array($field, ['path', 'ftppath'], true) ? "'$field'" : "''";
        } elseif (!in_array($type, [T_COMMENT, T_DOC_COMMENT, T_WHITESPACE, T_INLINE_HTML, T_ENCAPSED_AND_WHITESPACE], true)) {
            $code .= $value;
            continue;
        }
        $code .= str_repeat("\n", substr_count($value, "\n"));
    }
    preg_match_all('/\bStorageNode\s*\$([a-z_]\w*)|\$([a-z_]\w*)\s*=\s*new\s*StorageNode\b|\$([a-z_]\w*)\s+instanceof\s+StorageNode\b/i', $source, $typed, PREG_SET_ORDER);
    $named = [];
    foreach ($typed as $match) {
        $named[] = preg_quote(end($match), '~');
    }
    $receiver = '(?:[a-z0-9_]*(?:storagenode|node|master)[a-z0-9_]*|sn' . ($isStorageNode ? '|this' : '')
        . ($named ? '|' . implode('|', array_unique($named)) : '') . ')';
    preg_match_all(
        "~(?:\\$|->)$receiver\\s*\\??->\\s*(?:get\\s*\\(\\s*'((?:ftp)?path)'\\s*\\)|"
        . "\\{\\s*'((?:ftp)?path)'\\s*\\}|((?:ftp)?path)(?![a-z0-9_]|\\s*\\())~i",
        $code,
        $matches,
        PREG_SET_ORDER | PREG_OFFSET_CAPTURE
    );
    foreach ($matches as $match) {
        $line = 1 + substr_count(substr($code, 0, $match[0][1]), "\n");
        $expression = preg_replace('/\s+/', '', $match[0][0]);
        $reads[] = [$line, $expression];
    }
    $found = [];
    foreach ($reads as [$line, $expression]) {
        $location = $expression . ' | ' . trim($lines[$line - 1]);
        $found[$location] = ($found[$location] ?? 0) + 1;
    }
    ksort($found);
    return $found;
}

$allow = [
    // Frozen schema and migration column lists.
    'commons/schema.php' => [
        'SQL ngmRootPath | . "`ngmGroupID`,`ngmRootPath`,`ngmIsEnabled`,`ngmHostname`,"' => 1,
        'SQL ngmRootPath | . "`ngmRootPath` longtext NOT NULL,"' => 1,
    ],
    // Image-less post-init boot and multicast client handoff pending U2.
    'src/Boot/BootMenuBase.php' => [
        '$StorageNode->get(\'path\') | ? $StorageNode->get(\'path\')' => 1,
        '$StorageNode->get(\'path\') | trim($StorageNode->get(\'path\'), \'/\')' => 1,
    ],
    // Image-less default and multicast client handoff pending U2.
    'src/Boot/IpxeBootMenu.php' => [
        '$StorageNode->get(\'path\') | $imageRoot = $mc ? $StorageNode->get(\'path\') : self::resolvedImageRoot($Image, $StorageNode);' => 1,
        '$StorageNode->get(\'path\') | trim($StorageNode->get(\'path\'), \'/\'),' => 1,
    ],
    // Image-less boot default.
    'src/Boot/UbootBootMenu.php' => [
        '$StorageNode->get(\'path\') | trim((string)$StorageNode->get(\'path\'), \'/\'),' => 1,
    ],
    // Node configuration, status paths and legacy update snapshot.
    'src/Items/StorageNode.php' => [
        '$this->get(\'ftppath\') | ? (string)$this->get(\'ftppath\')' => 1,
        '$this->get(\'path\') | $imagePaths = [$this->get(\'path\')];' => 1,
        '$this->get(\'path\') | \'images\' => urlencode($this->get(\'path\')),' => 1,
        'SQL ngmFTPPath | \'SELECT ngmRootPath, ngmFTPPath FROM nfsGroupMembers WHERE ngmID = ? FOR UPDATE\'' => 1,
        'SQL ngmRootPath | \'SELECT ngmRootPath, ngmFTPPath FROM nfsGroupMembers WHERE ngmID = ? FOR UPDATE\'' => 1,
    ],
    // Phase 4 replication path selection.
    'src/Items/SyncPath.php' => [
        '$node->get(\'ftppath\') | $ftppath = (string)$node->get(\'ftppath\');' => 1,
    ],
    // Phase 4 archive storage maintenance.
    'src/Managers/ImageArchiveManager.php' => [
        'SQL ngmFTPPath | \'SELECT `ngmID`, `ngmFTPPath` FROM `nfsGroupMembers`\'' => 1,
    ],
    // HTTPS serving-node checks pending U3 and Phase 4 legacy paths.
    'src/Net/ContentEndpoint.php' => [
        'SQL ngmRootPath | \'SELECT `ngmHostname`, `ngmRootPath` FROM `nfsGroupMembers` \'' => 2,
        'SQL ngmRootPath | \'SELECT `ngmHostname`, `ngmRootPath`, `ngmServeHttps`, \'' => 1,
    ],
    // U3b upload staging and write alias capability.
    'src/Net/UploadToken.php' => [
        '$StorageNode->get(\'ftppath\') | $root = rtrim((string)$StorageNode->get(\'ftppath\'), \'/\');' => 1,
        '$StorageNode->get(\'ftppath\') | if (rtrim((string)$StorageNode->get(\'ftppath\'), \'/\')' => 1,
        '$StorageNode->get(\'path\') | !== rtrim((string)$StorageNode->get(\'path\'), \'/\')' => 1,
    ],
    // Node-level path prefixes for image selection.
    'src/Pages/ImageManagement.php' => [
        '$StorageNode->get(\'path\') | . $StorageNode->get(\'path\')' => 2,
    ],
    // Node-level storage capacity diagnostics.
    'src/Router/MetricsCounts.php' => [
        'SQL ngmRootPath | \'SELECT `ngmID`, `ngmGroupID`, `ngmHostname`, `ngmRootPath`, `ngmSshPort`, \'' => 1,
    ],
    // Phase 4 image scanning.
    'src/Service/FOGItemScanner.php' => [
        '$StorageNode->get(\'ftppath\') | if (\'\' === trim((string)$StorageNode->get(\'ftppath\'))) {' => 1,
    ],
    // Phase 4 image deletion and destination checks.
    'src/Service/FileDeleter.php' => [
        '$StorageNode->ftppath | $filepath = $StorageNode->ftppath;' => 1,
        '$StorageNode->ftppath | (string)$StorageNode->ftppath' => 1,
        '$StorageNode->ftppath | (string)($isSnapin ? $StorageNode->snapinpath : $StorageNode->ftppath),' => 1,
    ],
    // Phase 4 replication and cleanup.
    'src/Service/ImagePull.php' => [
        '$node->ftppath | $real = realpath((string)$node->ftppath);' => 1,
        '$node->ftppath | $root = rtrim((string)$node->ftppath, \'/\');' => 1,
        '$node->ftppath | [\'sweep\' => [\'root\' => (string)$node->ftppath, \'keep\' => array_values(array_map(\'intval\', $keep))]],' => 1,
        '$node->ftppath | if (null === ImageVerify::imageFolder((string)$node->ftppath, $imagePath)) {' => 1,
    ],
    // Phase 4 image sizing.
    'src/Service/ImageSize.php' => [
        '$StorageNode->get(\'ftppath\') | (string)$StorageNode->get(\'ftppath\'),' => 1,
    ],
    // Phase 4 image verification and archive lookup.
    'src/Service/ImageVerify.php' => [
        '$StorageNode->ftppath | $ftppath = (string)$StorageNode->ftppath;' => 1,
        '$StorageNode->ftppath | $paths[(string)$StorageNode->ftppath][] = (int)$StorageNode->id;' => 1,
        '$StorageNode->ftppath | (string)$StorageNode->ftppath,' => 3,
        '$StorageNode->ftppath | if ((string)$StorageNode->ftppath === $ftppath) {' => 1,
        '$node->ftppath | $paths[] = (string)$node->ftppath;' => 1,
    ],
    // U2 multicast sender root.
    'src/Service/MulticastManager.php' => [
        '$StorageNode->path | $StorageNode->path,' => 1,
    ],
    // Phase 4 chunk-index storage listing.
    'src/Util/ChunkIndexOverview.php' => [
        'SQL ngmFTPPath | . \'`ngmFTPPath` AS `root`, `ngmIsEnabled` AS `enabled`, \'' => 1,
    ],
    // Node-level legacy FOS script import.
    'src/Util/FosScriptImport.php' => [
        '$node->get(\'path\') | \'/\' . trim((string)$node->get(\'path\'), \'/\'),' => 1,
    ],
    // U3b WIM capture capability.
    'src/Util/ImagingEngine.php' => [
        '$StorageNode->get(\'ftppath\') | if (rtrim((string)$StorageNode->get(\'ftppath\'), \'/\')' => 1,
        '$StorageNode->get(\'path\') | !== rtrim((string)$StorageNode->get(\'path\'), \'/\')' => 1,
    ],
    // Resolver, installer registration and pool validation.
    'src/Util/StoragePaths.php' => [
        'SQL ngmFTPPath | \'SELECT n.ngmRootPath AS legacyPath, n.ngmFTPPath AS legacyFtpPath, n.ngmIsExternal AS isExternal, \'' => 1,
        'SQL ngmFTPPath | \'SELECT ngmID, ngmGroupID, ngmRootPath, ngmFTPPath, ngmHostname, ngmIsExternal FROM nfsGroupMembers WHERE ngmID = ? FOR UPDATE\',' => 1,
        'SQL ngmFTPPath | \'SELECT ngmID, ngmHostname, ngmRootPath, ngmFTPPath, ngmIsExternal FROM nfsGroupMembers \'' => 1,
        'SQL ngmFTPPath | \'SELECT ngmID, ngmRootPath, ngmFTPPath FROM nfsGroupMembers \'' => 1,
        'SQL ngmRootPath | \'SELECT n.ngmRootPath AS legacyPath, n.ngmFTPPath AS legacyFtpPath, n.ngmIsExternal AS isExternal, \'' => 1,
        'SQL ngmRootPath | \'SELECT n.ngmRootPath, n.ngmIsExternal, p.snpPath, p.snpFilesystemUUID, p.snpEnabled \'' => 1,
        'SQL ngmRootPath | \'SELECT ngmID, ngmGroupID, ngmRootPath, ngmFTPPath, ngmHostname, ngmIsExternal FROM nfsGroupMembers WHERE ngmID = ? FOR UPDATE\',' => 1,
        'SQL ngmRootPath | \'SELECT ngmID, ngmHostname, ngmRootPath, ngmFTPPath, ngmIsExternal FROM nfsGroupMembers \'' => 1,
        'SQL ngmRootPath | \'SELECT ngmID, ngmRootPath, ngmFTPPath FROM nfsGroupMembers \'' => 1,
        'SQL ngmRootPath | \'SELECT p.snpID, p.snpPath, p.snpFilesystemUUID, n.ngmRootPath \'' => 1,
    ],
];

$web = dirname(__DIR__) . '/packages/web/';
$seen = [];
$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($web, \FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($web)));
    if ('php' !== $file->getExtension()
        || 0 === strpos($relative, 'vendor/')
        || 0 === strpos($relative, 'lib/plugins/')
    ) {
        continue;
    }
    $reads = storageRootReads((string)file_get_contents($file->getPathname()), 'src/Items/StorageNode.php' === $relative);
    if ($reads) {
        $seen[$relative] = $reads;
    }
}
ksort($seen);

$fixtures = [
    '<?php $StorageNode->get("path"); $node?->ftppath; $this->StorageNode->{"path"};' => 3,
    '<?php function source(StorageNode $source) { return $source->get("path"); }' => 1,
    '<?php $source = new StorageNode(); $source->ftppath;' => 1,
    '<?php $sql = "SELECT n.ngmRootPath, n.ngmFTPPath FROM nfsGroupMembers n";' => 2,
    '<?php $Image->get("path"); $Image->path; $Snapin->get("path"); // $node->path' => 0,
    '<?php $node->get("snapinpath"); $node->path(); $record["ngmRootPath"];' => 0,
    '<?php $node->get($field); $node->pathName;' => 0,
];
$failed = false;
foreach ($fixtures as $fixture => $expected) {
    if (array_sum(storageRootReads($fixture)) !== $expected) {
        fwrite(STDERR, "Unexpected read count for fixture: $fixture\n");
        $failed = true;
    }
}
foreach (array_unique(array_merge(array_keys($allow), array_keys($seen))) as $file) {
    $expected = $allow[$file] ?? [];
    $actual = $seen[$file] ?? [];
    foreach (array_unique(array_merge(array_keys($expected), array_keys($actual))) as $line) {
        if (($expected[$line] ?? 0) !== ($actual[$line] ?? 0)) {
            fwrite(STDERR, "$file: new or stale storage read allowance for $line\n");
            $failed = true;
        }
    }
}
if ($failed) {
    exit(1);
}
echo "Storage-node image path source gate passed.\n";
