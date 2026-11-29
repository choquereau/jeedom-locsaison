<?php

if (php_sapi_name() !== 'cli') {
	exit(1);
}

$root = dirname(__DIR__);
$files = array(
	'core/class/locsaison.class.php' => true,
	'core/ajax/locsaison.ajax.php' => true,
	'desktop/php/locsaison.php' => false,
	'desktop/js/locsaison.js' => false,
	'plugin_info/configuration.php' => false,
);
$failures = 0;

$info = json_decode(file_get_contents($root . '/plugin_info/info.json'), true);
if (!is_array($info)) {
	echo "ECHEC  plugin_info/info.json illisible\n";
	exit(1);
}
foreach (array('id', 'name', 'description', 'licence', 'author', 'require', 'category', 'changelog', 'documentation', 'changelog_beta', 'documentation_beta') as $field) {
	if (empty($info[$field])) {
		echo "ECHEC  info.json : champ obligatoire absent : $field\n";
		$failures++;
	}
}

$languages = isset($info['language']) ? $info['language'] : array();
foreach ($languages as $language) {
	if (!is_file($root . '/docs/' . $language . '/index.md') || !is_file($root . '/docs/' . $language . '/changelog.md')) {
		echo "ECHEC  documentation ou changelog manquant pour $language\n";
		$failures++;
	}
	if ($language == 'fr_FR') {
		continue;
	}
	$translation = json_decode(file_get_contents($root . '/core/i18n/' . $language . '.json'), true);
	if (!is_array($translation)) {
		echo "ECHEC  core/i18n/$language.json illisible\n";
		$failures++;
		continue;
	}
	$count = 0;
	foreach ($files as $file => $isPhp) {
		$content = file_get_contents($root . '/' . $file);
		$texts = array();
		if ($isPhp && preg_match_all("/__\\('((?:[^'\\\\]|\\\\.)*)'\\s*,\\s*__FILE__\\)/", $content, $matches)) {
			foreach ($matches[1] as $text) {
				$texts[] = str_replace("\\'", "'", $text);
			}
		}
		if (preg_match_all('/\\{\\{(.*?)\\}\\}/s', $content, $matches)) {
			foreach ($matches[1] as $text) {
				$texts[] = $text;
			}
		}
		$key = 'plugins/' . $info['id'] . '/' . $file;
		foreach (array_unique($texts) as $text) {
			if (trim($text) === '') {
				continue;
			}
			$count++;
			if (!isset($translation[$key][$text]) || $translation[$key][$text] === '') {
				echo "ECHEC  $language : traduction manquante dans $file : $text\n";
				$failures++;
			} elseif (!$isPhp && strpos($translation[$key][$text], "'") !== false) {
				echo "ECHEC  $language : apostrophe dans une traduction de $file : $text\n";
				$failures++;
			}
		}
	}
	echo "$language : $count textes vérifiés\n";
}

echo ($failures == 0) ? "Traductions complètes\n" : "$failures échec(s)\n";
exit($failures > 0 ? 1 : 0);
