<?php
if (!isConnect('admin')) {
	throw new Exception('{{401 - Accès non autorisé}}');
}
$plugin = plugin::byId('locsaison');
sendVarToJS('eqType', $plugin->getId());
$eqLogics = eqLogic::byType($plugin->getId());
$devMode = (config::byKey('devMode', 'locsaison', 0) == 1);
?>

<div class="row row-overflow">
	<div class="col-xs-12 eqLogicThumbnailDisplay">
		<legend><i class="fas fa-cog"></i> {{Gestion}}</legend>
		<div class="eqLogicThumbnailContainer">
			<div class="cursor eqLogicAction logoPrimary" data-action="add">
				<i class="fas fa-plus-circle"></i>
				<br>
				<span>{{Ajouter}}</span>
			</div>
			<div class="cursor eqLogicAction logoSecondary" data-action="gotoPluginConf">
				<i class="fas fa-wrench"></i>
				<br>
				<span>{{Configuration}}</span>
			</div>
		</div>
		<legend><i class="fas fa-home"></i> {{Mes logements}}</legend>
		<?php
		if (count($eqLogics) == 0) {
			echo '<br><div class="text-center" style="font-size:1.2em;font-weight:bold;">{{Aucun logement, cliquer sur "Ajouter" pour commencer}}</div>';
		} else {
			echo '<div class="input-group" style="margin:5px;">';
			echo '<input class="form-control roundedLeft" placeholder="{{Rechercher}}" id="in_searchEqlogic">';
			echo '<div class="input-group-btn">';
			echo '<a id="bt_resetSearch" class="btn" style="width:30px"><i class="fas fa-times"></i></a>';
			echo '<a class="btn roundedRight hidden" id="bt_pluginDisplayAsTable" data-coreSupport="1" data-state="0"><i class="fas fa-grip-lines"></i></a>';
			echo '</div>';
			echo '</div>';
			echo '<div class="eqLogicThumbnailContainer">';
			foreach ($eqLogics as $eqLogic) {
				$opacity = ($eqLogic->getIsEnable()) ? '' : 'disableCard';
				echo '<div class="eqLogicDisplayCard cursor ' . $opacity . '" data-eqLogic_id="' . $eqLogic->getId() . '">';
				echo '<img src="' . $eqLogic->getImage() . '"/>';
				echo '<br>';
				echo '<span class="name">' . $eqLogic->getHumanName(true, true) . '</span>';
				echo '<span class="hiddenAsCard displayTableRight hidden">';
				echo ($eqLogic->getIsVisible() == 1) ? '<i class="fas fa-eye" title="{{Equipement visible}}"></i>' : '<i class="fas fa-eye-slash" title="{{Equipement non visible}}"></i>';
				echo '</span>';
				echo '</div>';
			}
			echo '</div>';
		}
		?>
	</div>

	<div class="col-xs-12 eqLogic" style="display: none;">
		<div class="input-group pull-right" style="display:inline-flex;">
			<span class="input-group-btn">
				<a class="btn btn-sm btn-default eqLogicAction roundedLeft" data-action="configure"><i class="fas fa-cogs"></i><span class="hidden-xs"> {{Configuration avancée}}</span>
				</a><a class="btn btn-sm btn-default eqLogicAction" data-action="copy"><i class="fas fa-copy"></i><span class="hidden-xs"> {{Dupliquer}}</span>
				</a><a class="btn btn-sm btn-success eqLogicAction" data-action="save"><i class="fas fa-check-circle"></i> {{Sauvegarder}}
				</a><a class="btn btn-sm btn-danger eqLogicAction roundedRight" data-action="remove"><i class="fas fa-minus-circle"></i> {{Supprimer}}
				</a>
			</span>
		</div>
		<ul class="nav nav-tabs" role="tablist">
			<li role="presentation"><a href="#" class="eqLogicAction" aria-controls="home" role="tab" data-toggle="tab" data-action="returnToThumbnailDisplay"><i class="fas fa-arrow-circle-left"></i></a></li>
			<li role="presentation" class="active"><a href="#eqlogictab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-home"></i> {{Logement}}</a></li>
			<li role="presentation"><a href="#actiontab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-play"></i> {{Actions}}</a></li>
			<li role="presentation"><a href="#staytab" aria-controls="home" role="tab" data-toggle="tab"><i class="far fa-calendar-alt"></i> {{Séjours}}</a></li>
			<li role="presentation"><a href="#commandtab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-list"></i> {{Commandes}}</a></li>
			<li role="presentation"><a href="#helptab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-question-circle"></i> {{Aide}}</a></li>
		</ul>
		<div class="tab-content">
			<div role="tabpanel" class="tab-pane active" id="eqlogictab">
				<form class="form-horizontal">
					<fieldset>
						<div class="col-lg-6">
							<legend><i class="fas fa-wrench"></i> {{Paramètres généraux}}</legend>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Nom du logement}}</label>
								<div class="col-sm-6">
									<input type="text" class="eqLogicAttr form-control" data-l1key="id" style="display:none;">
									<input type="text" class="eqLogicAttr form-control" data-l1key="name" placeholder="{{Nom du logement}}">
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Objet parent}}</label>
								<div class="col-sm-6">
									<select id="sel_object" class="eqLogicAttr form-control" data-l1key="object_id">
										<option value="">{{Aucun}}</option>
										<?php
										$options = '';
										foreach ((jeeObject::buildTree(null, false)) as $object) {
											$options .= '<option value="' . $object->getId() . '">' . str_repeat('&nbsp;&nbsp;', $object->getConfiguration('parentNumber')) . $object->getName() . '</option>';
										}
										echo $options;
										?>
									</select>
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Catégorie}}</label>
								<div class="col-sm-6">
									<?php
									foreach (jeedom::getConfiguration('eqLogic:category') as $key => $value) {
										echo '<label class="checkbox-inline">';
										echo '<input type="checkbox" class="eqLogicAttr" data-l1key="category" data-l2key="' . $key . '" >' . $value['name'];
										echo '</label>';
									}
									?>
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Options}}</label>
								<div class="col-sm-6">
									<label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isEnable" checked>{{Activer}}</label>
									<label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isVisible" checked>{{Visible}}</label>
								</div>
							</div>

							<legend><i class="far fa-calendar-alt"></i> {{Calendriers}}</legend>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Adresses iCal}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Une adresse par ligne : lien d'export du calendrier Airbnb, Booking, etc. Deux réservations aux mêmes dates ne sont comptées qu'une fois.}}"></i></sup>
								</label>
								<div class="col-sm-8">
									<textarea class="eqLogicAttr form-control" rows="4" data-l1key="configuration" data-l2key="icalUrls" placeholder="https://www.airbnb.fr/calendar/ical/..."></textarea>
									<span class="help-block">{{Collez ici le lien d'export du calendrier de l'annonce, un par ligne si le logement est sur plusieurs sites. L'onglet Aide indique où le trouver sur Airbnb et Booking.}}</span>
									<a class="btn btn-sm btn-primary" id="bt_locsaisonTestSources"><i class="fas fa-check-double"></i> {{Tester les liens}}</a>
									<span class="help-block">{{Le test lit les calendriers avec les réglages affichés, sans rien enregistrer ni déclencher.}}</span>
								</div>
							</div>
							<div class="form-group">
								<div class="col-sm-12" id="div_locsaisonSourceTest"></div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Libellés à ignorer}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Les événements dont le titre contient l'un de ces textes ne sont pas des séjours (jours bloqués). Séparez les textes par un point-virgule.}}"></i></sup>
								</label>
								<div class="col-sm-8">
									<input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="ignoreKeywords" placeholder="Airbnb (Not available)">
								</div>
							</div>

							<legend><i class="far fa-clock"></i> {{Horaires}}</legend>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Heure d'arrivée}}
									<sup><i class="fas fa-question-circle tooltips" title="{{Les calendriers ne donnent que les dates : cette heure est appliquée au jour d'arrivée.}}"></i></sup>
								</label>
								<div class="col-sm-3">
									<input type="time" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="checkinTime">
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Heure de départ}}</label>
								<div class="col-sm-3">
									<input type="time" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="checkoutTime">
								</div>
							</div>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Préparation avant l'arrivée}} <sub>(h)</sub>
									<sup><i class="fas fa-question-circle tooltips" title="{{Nombre d'heures avant l'arrivée où les actions de préparation sont lancées. Si un autre séjour se termine entre-temps, la préparation attend son départ.}}"></i></sup>
								</label>
								<div class="col-sm-3">
									<input type="number" min="0" step="any" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="preArrivalHours">
								</div>
							</div>
						</div>

						<div class="col-lg-6">
							<legend><i class="fas fa-info"></i> {{Informations}}</legend>
							<div class="form-group">
								<label class="col-sm-4 control-label">{{Description}}</label>
								<div class="col-sm-6">
									<textarea class="form-control eqLogicAttr autogrow" data-l1key="comment"></textarea>
								</div>
							</div>
						</div>
					</fieldset>
				</form>
			</div>

			<div role="tabpanel" class="tab-pane" id="actiontab">
				<br>
				<div class="alert alert-info">
					{{Chaque liste est lancée une seule fois par séjour. Dans les options des actions (titre, message...), vous pouvez utiliser}} #logement#, #arrivee#, #depart#, #nuits#, #reservation#, #code# {{et}} #tel4#.
					{{« Tester ces actions » lance tout de suite les actions affichées, avec le prochain séjour connu.}}
				</div>
				<form class="form-horizontal">
					<fieldset>
						<legend>
							<i class="fas fa-fire"></i> {{Avant l'arrivée (préparation)}}
							<a class="btn btn-sm btn-success pull-right addAction" data-type="actionPreArrival"><i class="fas fa-plus-circle"></i> {{Ajouter une action}}</a>
							<a class="btn btn-sm btn-default pull-right bt_locsaisonTestActions" data-type="actionPreArrival" data-test="prep" style="margin-right:5px;"><i class="fas fa-play"></i> {{Tester ces actions}}</a>
						</legend>
						<div id="div_actionPreArrival" class="col-xs-12"></div>
					</fieldset>
				</form>
				<form class="form-horizontal">
					<fieldset>
						<legend>
							<i class="fas fa-sign-in-alt"></i> {{À l'arrivée}}
							<a class="btn btn-sm btn-success pull-right addAction" data-type="actionArrival"><i class="fas fa-plus-circle"></i> {{Ajouter une action}}</a>
							<a class="btn btn-sm btn-default pull-right bt_locsaisonTestActions" data-type="actionArrival" data-test="arrival" style="margin-right:5px;"><i class="fas fa-play"></i> {{Tester ces actions}}</a>
						</legend>
						<div id="div_actionArrival" class="col-xs-12"></div>
					</fieldset>
				</form>
				<form class="form-horizontal">
					<fieldset>
						<legend>
							<i class="fas fa-sign-out-alt"></i> {{Au départ (ou si la réservation est annulée après la préparation)}}
							<a class="btn btn-sm btn-success pull-right addAction" data-type="actionDeparture"><i class="fas fa-plus-circle"></i> {{Ajouter une action}}</a>
							<a class="btn btn-sm btn-default pull-right bt_locsaisonTestActions" data-type="actionDeparture" data-test="departure" style="margin-right:5px;"><i class="fas fa-play"></i> {{Tester ces actions}}</a>
						</legend>
						<div id="div_actionDeparture" class="col-xs-12"></div>
					</fieldset>
				</form>
				<form class="form-horizontal">
					<fieldset>
						<legend>
							<i class="fas fa-stopwatch"></i> {{Déclencheurs supplémentaires}}
							<a class="btn btn-sm btn-success pull-right" id="bt_locsaisonAddTrigger"><i class="fas fa-plus-circle"></i> {{Ajouter un déclencheur}}</a>
						</legend>
						<span class="help-block">{{Chaque déclencheur lance ses propres actions à un délai choisi avant ou après l'arrivée ou le départ, une seule fois par séjour. Exemples : chauffe-eau 6 heures avant l'arrivée, message de ménage 30 minutes après le départ. Un déclencheur ajouté alors que son heure est déjà passée pour un séjour n'est pas rattrapé pour ce séjour. Variable supplémentaire : #declencheur#.}}</span>
						<div id="div_locsaisonTriggers" class="col-xs-12"></div>
					</fieldset>
				</form>
				<form class="form-horizontal">
					<fieldset>
						<legend>
							<i class="fas fa-exclamation-triangle"></i> {{Si le calendrier n'est plus lu}}
							<a class="btn btn-sm btn-success pull-right addAction" data-type="actionSyncAlert"><i class="fas fa-plus-circle"></i> {{Ajouter une action}}</a>
							<a class="btn btn-sm btn-default pull-right bt_locsaisonTestActions" data-type="actionSyncAlert" data-test="alert" style="margin-right:5px;"><i class="fas fa-play"></i> {{Tester ces actions}}</a>
						</legend>
						<span class="help-block">{{Lancées quand aucune lecture n'a réussi depuis le délai réglé dans la configuration du plugin. Un message est de toute façon ajouté au centre de messages. Variables utilisables : #logement# et #derniere_synchro#.}}</span>
						<div id="div_actionSyncAlert" class="col-xs-12"></div>
					</fieldset>
				</form>
			</div>

			<div role="tabpanel" class="tab-pane" id="staytab">
				<br>
				<a class="btn btn-sm btn-primary" id="bt_locsaisonSync"><i class="fas fa-sync"></i> {{Synchroniser maintenant}}</a>
				<span id="span_locsaisonSync" style="margin-left:10px;"></span>
				<br><br>
				<div class="table-responsive">
					<table id="table_locsaisonStays" class="table table-bordered table-condensed">
						<thead>
							<tr>
								<th>{{Préparation}}</th>
								<th>{{Arrivée}}</th>
								<th>{{Départ}}</th>
								<th>{{Nuits}}</th>
								<th>{{Réservation}}</th>
								<th>{{Code}}</th>
								<th>{{État}}</th>
								<th>{{Déclencheurs}}</th>
							</tr>
						</thead>
						<tbody>
						</tbody>
					</table>
				</div>
				<?php if ($devMode) { ?>
				<legend><i class="fas fa-flask"></i> {{Calendrier de démonstration}}</legend>
				<div class="alert alert-info">
					{{Crée le fichier data/demo.ics avec un faux séjour. Saisissez ensuite demo.ics dans « Adresses iCal » et sauvegardez : la préparation part aussitôt, puis l'arrivée et le départ aux heures indiquées.}}
				</div>
				<form class="form-inline">
					<label>{{Arrivée dans}}</label>
					<input type="number" min="1" class="form-control input-sm" id="in_locsaisonDemoArrival" value="10" style="width:80px;"> <label>{{min, durée}}</label>
					<input type="number" min="1" class="form-control input-sm" id="in_locsaisonDemoDuration" value="10" style="width:80px;"> <label>{{min}}</label>
					<a class="btn btn-sm btn-default" id="bt_locsaisonDemo"><i class="fas fa-magic"></i> {{Générer demo.ics}}</a>
				</form>
				<?php } ?>
			</div>

			<div role="tabpanel" class="tab-pane" id="commandtab">
				<br><br>
				<div class="table-responsive">
					<table id="table_cmd" class="table table-bordered table-condensed">
						<thead>
							<tr>
								<th class="hidden-xs" style="min-width:50px;width:70px;">ID</th>
								<th style="min-width:200px;width:350px;">{{Nom}}</th>
								<th>{{Type}}</th>
								<th style="min-width:260px;">{{Options}}</th>
								<th>{{Etat}}</th>
								<th style="min-width:80px;width:200px;">{{Actions}}</th>
							</tr>
						</thead>
						<tbody>
						</tbody>
					</table>
				</div>
			</div>

			<div role="tabpanel" class="tab-pane" id="helptab">
				<br>
				<div class="col-lg-6">
					<legend><i class="fas fa-shoe-prints"></i> {{Mise en route}}</legend>
					<ol>
						<li>{{Onglet Logement : collez le lien d'export du calendrier, puis cliquez sur « Tester les liens ». Vos réservations doivent apparaître.}}</li>
						<li>{{Réglez l'heure d'arrivée, l'heure de départ et le délai de préparation.}}</li>
						<li>{{Onglet Actions : ajoutez ce que Jeedom doit faire avant l'arrivée, à l'arrivée et au départ.}}</li>
						<li>{{Pour une action à un autre moment (chauffe-eau plus tôt, message après le départ...), ajoutez un déclencheur supplémentaire.}}</li>
						<li>{{Cliquez sur « Tester ces actions » pour vérifier chaque liste sans attendre une réservation.}}</li>
						<li>{{Sauvegardez. L'onglet Séjours montre ensuite ce que le plugin a prévu.}}</li>
					</ol>

					<legend><i class="fas fa-link"></i> {{Où trouver le lien du calendrier}}</legend>
					<p><strong>Airbnb</strong></p>
					<ol>
						<li>{{Ouvrez le calendrier de l'annonce en mode hôte.}}</li>
						<li>{{Allez dans les réglages de disponibilité.}}</li>
						<li>{{Dans la partie consacrée à la synchronisation des calendriers, choisissez d'exporter le calendrier.}}</li>
						<li>{{Copiez le lien proposé : il se termine par .ics suivi d'une clé.}}</li>
					</ol>
					<p><strong>Booking.com</strong></p>
					<ol>
						<li>{{Dans l'extranet, ouvrez le calendrier (menu Tarifs et disponibilités, ou Calendrier et tarifs selon la version).}}</li>
						<li>{{Cliquez sur « Synchroniser les calendriers », puis sur l'export du calendrier.}}</li>
						<li>{{Copiez le lien proposé.}}</li>
					</ol>
					<p>{{Les intitulés de ces sites changent parfois : cherchez les mots « synchroniser » et « exporter » dans la page du calendrier. Ce lien donne accès à vos réservations, ne le partagez pas.}}</p>
				</div>
				<div class="col-lg-6">
					<legend><i class="fas fa-lightbulb"></i> {{Exemples d'actions}}</legend>
					<p><strong>{{Chauffage}}</strong></p>
					<ul>
						<li>{{Avant l'arrivée : la commande « Confort » de votre thermostat ou « On » de votre radiateur.}}</li>
						<li>{{Au départ : la commande « Eco » ou « Off ».}}</li>
					</ul>
					<p><strong>{{Prévenir la personne chargée du ménage}}</strong></p>
					<ul>
						<li>{{Au départ : une commande de notification (SMS, Telegram, application mobile...) avec le message}} <code>Ménage à faire : #logement#, départ #depart#</code></li>
					</ul>
					<p><strong>{{Chauffe-eau plus tôt que le chauffage}}</strong></p>
					<ul>
						<li>{{Déclencheur supplémentaire « Chauffe-eau », 6 heures avant l'arrivée : la commande « On » du chauffe-eau.}}</li>
						<li>{{Déclencheur supplémentaire « Ménage », 30 minutes après le départ : votre notification.}}</li>
					</ul>
					<p><strong>{{Lancer un scénario}}</strong></p>
					<ul>
						<li>{{Dans n'importe quelle liste : le mot-clé}} <code>scenario</code>{{, puis choisissez le scénario et l'action « Lancer ».}}</li>
					</ul>
					<p><strong>{{Garder une trace}}</strong></p>
					<ul>
						<li>{{Le mot-clé}} <code>message</code> {{écrit dans le centre de messages de Jeedom, pratique pour un premier essai :}} <code>Arrivée #logement# le #arrivee# (#nuits# nuits)</code></li>
					</ul>

					<legend><i class="fas fa-user-shield"></i> {{Données personnelles}}</legend>
					<p>{{Le plugin lit les calendriers directement depuis votre Jeedom et n'envoie aucune donnée à son auteur ni à un tiers. Il conserve dans Jeedom les dates des séjours, le titre de la réservation et, quand le calendrier les fournit, le code de réservation et les quatre derniers chiffres du téléphone du voyageur, jusqu'à deux jours après le départ. Ces informations ne sortent de Jeedom que par les actions que vous configurez vous-même (une notification, par exemple).}}</p>

					<legend><i class="fas fa-question"></i> {{Questions fréquentes}}</legend>
					<p><strong>{{Des jours bloqués apparaissent comme des séjours.}}</strong> {{Ajoutez leur titre dans « Libellés à ignorer », séparé par un point-virgule. Booking donne le même titre aux réservations et aux jours fermés : ils ne peuvent pas être distingués.}}</p>
					<p><strong>{{Une action est partie avec une minute de retard.}}</strong> {{C'est normal : l'état des séjours est réévalué une fois par minute.}}</p>
					<p><strong>{{Le calendrier n'est plus lu.}}</strong> {{Cliquez sur « Tester les liens » : le message indique si le lien est refusé, si le site est injoignable ou si l'adresse n'est pas un calendrier.}}</p>
				</div>
			</div>

		</div>
	</div>
</div>

<?php include_file('desktop', 'locsaison', 'js', 'locsaison'); ?>
<?php include_file('core', 'plugin.template', 'js'); ?>
