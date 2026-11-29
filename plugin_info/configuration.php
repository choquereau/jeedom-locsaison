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
			<label class="col-md-4 control-label">{{Intervalle de synchronisation des calendriers}} <sub>(min)</sub>
				<sup><i class="fas fa-question-circle tooltips" title="{{Délai entre deux lectures des calendriers iCal. 30 minutes par défaut, 5 minutes au minimum.}}"></i></sup>
			</label>
			<div class="col-md-2">
				<input type="number" min="5" class="configKey form-control" data-l1key="syncInterval" placeholder="30" />
			</div>
		</div>
	</fieldset>
</form>
