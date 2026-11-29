<?php

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';
include_file('core', 'authentification', 'php');
if (!isConnect()) {
	include_file('desktop', '404', 'php');
	die();
}
?>
<form class="form-horizontal">
	<fieldset>
		<div class="form-group">
			<label class="col-md-4 control-label">{{Lecture des calendriers toutes les}} <sub>(min)</sub>
				<sup><i class="fas fa-question-circle tooltips" title="{{Délai entre deux lectures des calendriers iCal. 30 minutes par défaut, 5 minutes au minimum.}}"></i></sup>
			</label>
			<div class="col-md-2">
				<input type="number" min="5" class="configKey form-control" data-l1key="syncInterval" placeholder="30" />
			</div>
		</div>
		<div class="form-group">
			<label class="col-md-4 control-label">{{Alerter si un calendrier n'est plus lu depuis}} <sub>(h)</sub>
				<sup><i class="fas fa-question-circle tooltips" title="{{Au-delà de ce délai sans lecture réussie, un message est ajouté au centre de messages et les actions d'alerte du logement sont lancées. 6 heures par défaut, 0 pour désactiver.}}"></i></sup>
			</label>
			<div class="col-md-2">
				<input type="number" min="0" step="any" class="configKey form-control" data-l1key="staleHours" placeholder="6" />
			</div>
		</div>
		<div class="form-group">
			<label class="col-md-4 control-label">{{Mode développeur}}
				<sup><i class="fas fa-question-circle tooltips" title="{{Affiche dans l'onglet Séjours un outil qui crée un faux séjour de quelques minutes, pour tester les déclenchements.}}"></i></sup>
			</label>
			<div class="col-md-2">
				<input type="checkbox" class="configKey" data-l1key="devMode" />
			</div>
		</div>
	</fieldset>
</form>
