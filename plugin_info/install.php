<?php

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';

function locsaison_install() {
}

function locsaison_update() {
	foreach (eqLogic::byType('locsaison') as $eqLogic) {
		$eqLogic->save();
	}
}

function locsaison_remove() {
}
