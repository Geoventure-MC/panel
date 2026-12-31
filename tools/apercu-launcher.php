<?php

/**
 * Copie l'interface du launcher dans public/launcher-preview/, pour l'aperçu de l'UI Studio.
 * À relancer quand le dossier frontend/ de Launcher-v3 change :
 *
 *   php tools/apercu-launcher.php ../Launcher-v3/frontend
 *
 * pont.js (faux pont Tauri de l'aperçu) appartient au panel et n'est pas touché.
 */
$source = rtrim($argv[1] ?? '', '/\\');
$target = dirname(__DIR__) . '/public/launcher-preview';
if ($source === '' || !is_file("$source/ui-layout.js") || !is_file("$source/index.html")) {
    fwrite(STDERR, "Dossier frontend/ du launcher introuvable ou trop ancien (ui-layout.js absent).\n");
    exit(1);
}

$count = 0;
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($source) + 1));
    $destination = "$target/$relative";
    if (!is_dir(dirname($destination))) {
        mkdir(dirname($destination), 0755, true);
    }
    $content = file_get_contents($file->getPathname());
    if ($relative === 'index.html') {
        $content = str_replace('<script src="i18n.js"></script>', "<script src=\"pont.js\"></script>\n  <script src=\"i18n.js\"></script>", $content, $n);
        if ($n !== 1) {
            fwrite(STDERR, "index.html : point d'insertion du pont introuvable.\n");
            exit(1);
        }
    }
    file_put_contents($destination, $content);
    $count++;
}
echo "$count fichiers copiés dans public/launcher-preview\n";
