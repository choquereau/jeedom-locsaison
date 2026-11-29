<?php

require_once __DIR__ . '/../../../../core/php/core.inc.php';
require_once __DIR__ . '/locsaisonIcal.class.php';
require_once __DIR__ . '/locsaisonEngine.class.php';

class locsaison extends eqLogic {

	const DATE_FORMAT = 'd/m/Y H:i';

	public static function cron() {
		foreach (self::byType(__CLASS__, true) as $eqLogic) {
			try {
				$eqLogic->tick(false);
			} catch (Throwable $e) {
				log::add(__CLASS__, 'error', $eqLogic->getHumanName() . ' : ' . $e->getMessage());
			}
		}
	}

	public static function dataPath() {
		return realpath(__DIR__ . '/../..') . '/data';
	}

	public static function writeDemoCalendar($_arrivalMinutes, $_durationMinutes) {
		$arrival = max(1, (int) $_arrivalMinutes);
		$duration = max(1, (int) $_durationMinutes);
		$start = time() + $arrival * 60;
		$end = $start + $duration * 60;
		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//locsaison//demo//FR',
			'BEGIN:VEVENT',
			'UID:demo-' . $start . '@locsaison',
			'DTSTART:' . gmdate('Ymd\THis\Z', $start),
			'DTEND:' . gmdate('Ymd\THis\Z', $end),
			'SUMMARY:Reserved',
			'DESCRIPTION:Reservation URL: https://www.airbnb.com/hosting/reservations/details/HMDEMO0001\nPhone Number (Last 4 Digits): 1234',
			'END:VEVENT',
			'END:VCALENDAR',
		);
		$dir = self::dataPath();
		if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
			throw new Exception(__('Impossible de créer le dossier data du plugin', __FILE__));
		}
		if (file_put_contents($dir . '/demo.ics', implode("\r\n", $lines) . "\r\n") === false) {
			throw new Exception(__('Impossible d\'écrire data/demo.ics (droits du dossier ?)', __FILE__));
		}
		return array(
			'file' => 'demo.ics',
			'checkin' => date(self::DATE_FORMAT, $start),
			'checkout' => date(self::DATE_FORMAT, $end),
		);
	}

	private static function commandDefinitions() {
		return array(
			'phase' => array('name' => __('Phase', __FILE__), 'type' => 'info', 'subType' => 'string', 'visible' => 1),
			'occupied' => array('name' => __('Occupé', __FILE__), 'type' => 'info', 'subType' => 'binary', 'visible' => 1),
			'preparation' => array('name' => __('Préparation', __FILE__), 'type' => 'info', 'subType' => 'binary', 'visible' => 0),
			'next_checkin' => array('name' => __('Prochaine arrivée', __FILE__), 'type' => 'info', 'subType' => 'string', 'visible' => 1),
			'next_checkout' => array('name' => __('Prochain départ', __FILE__), 'type' => 'info', 'subType' => 'string', 'visible' => 1),
			'hours_before_checkin' => array('name' => __('Heures avant arrivée', __FILE__), 'type' => 'info', 'subType' => 'numeric', 'unit' => 'h', 'visible' => 0),
			'nights' => array('name' => __('Nuits', __FILE__), 'type' => 'info', 'subType' => 'numeric', 'visible' => 1),
			'checkin_today' => array('name' => __('Arrivée aujourd\'hui', __FILE__), 'type' => 'info', 'subType' => 'binary', 'visible' => 0),
			'checkout_today' => array('name' => __('Départ aujourd\'hui', __FILE__), 'type' => 'info', 'subType' => 'binary', 'visible' => 0),
			'summary' => array('name' => __('Réservation', __FILE__), 'type' => 'info', 'subType' => 'string', 'visible' => 0),
			'reservation_code' => array('name' => __('Code réservation', __FILE__), 'type' => 'info', 'subType' => 'string', 'visible' => 0),
			'phone_last4' => array('name' => __('Téléphone (4 derniers chiffres)', __FILE__), 'type' => 'info', 'subType' => 'string', 'visible' => 0),
			'last_sync' => array('name' => __('Dernière synchronisation', __FILE__), 'type' => 'info', 'subType' => 'string', 'visible' => 0),
			'sync_ok' => array('name' => __('Synchronisation OK', __FILE__), 'type' => 'info', 'subType' => 'binary', 'visible' => 0),
			'refresh' => array('name' => __('Rafraîchir', __FILE__), 'type' => 'action', 'subType' => 'other', 'visible' => 1),
		);
	}

	private static function splitList($_value, $_pattern) {
		$items = array();
		foreach (preg_split($_pattern, (string) $_value) as $item) {
			$item = trim($item);
			if ($item !== '') {
				$items[] = $item;
			}
		}
		return $items;
	}

	private static function normalizeTime($_value, $_default) {
		if (preg_match('/^(\d{1,2})[:hH](\d{2})$/', trim((string) $_value), $m) && (int) $m[1] < 24 && (int) $m[2] < 60) {
			return sprintf('%02d:%02d', $m[1], $m[2]);
		}
		return $_default;
	}

	private static function download($_source) {
		if (!preg_match('#^https?://#i', $_source)) {
			$path = self::dataPath() . '/' . basename($_source);
			if (!is_file($path)) {
				throw new Exception(__('Fichier introuvable dans le dossier data du plugin', __FILE__) . ' : ' . basename($_source));
			}
			return file_get_contents($path);
		}
		$curl = curl_init($_source);
		curl_setopt_array($curl, array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_MAXREDIRS => 3,
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT => 20,
			CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; Jeedom locsaison)',
		));
		if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTP')) {
			curl_setopt($curl, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
			curl_setopt($curl, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
		}
		$content = curl_exec($curl);
		$error = curl_error($curl);
		$code = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
		curl_close($curl);
		if ($content === false) {
			throw new Exception(__('Téléchargement impossible', __FILE__) . ' : ' . $error);
		}
		if ($code != 200) {
			throw new Exception(__('Réponse HTTP inattendue', __FILE__) . ' : ' . $code);
		}
		return $content;
	}

	public function preInsert() {
		$this->setIsEnable(1);
		$this->setIsVisible(1);
		$defaults = array(
			'checkinTime' => '15:00',
			'checkoutTime' => '11:00',
			'preArrivalHours' => 3,
			'ignoreKeywords' => 'Airbnb (Not available)',
		);
		foreach ($defaults as $key => $value) {
			if ($this->getConfiguration($key, '') === '') {
				$this->setConfiguration($key, $value);
			}
		}
	}

	public function preSave() {
		$this->setConfiguration('checkinTime', self::normalizeTime($this->getConfiguration('checkinTime'), '15:00'));
		$this->setConfiguration('checkoutTime', self::normalizeTime($this->getConfiguration('checkoutTime'), '11:00'));
		$hours = str_replace(',', '.', (string) $this->getConfiguration('preArrivalHours', 3));
		$this->setConfiguration('preArrivalHours', is_numeric($hours) ? max(0, (float) $hours) : 3);
	}

	public function postSave() {
		$order = 0;
		foreach (self::commandDefinitions() as $logicalId => $definition) {
			$cmd = $this->getCmd(null, $logicalId);
			if (!is_object($cmd)) {
				$cmd = new locsaisonCmd();
				$cmd->setLogicalId($logicalId);
				$cmd->setEqLogic_id($this->getId());
				$cmd->setName($definition['name']);
				$cmd->setType($definition['type']);
				$cmd->setSubType($definition['subType']);
				$cmd->setIsVisible($definition['visible']);
				$cmd->setIsHistorized(0);
				$cmd->setOrder($order);
				if (isset($definition['unit'])) {
					$cmd->setUnite($definition['unit']);
				}
				$cmd->save();
			}
			$order++;
		}
		if ($this->getIsEnable() != 1) {
			return;
		}
		try {
			$this->tick(true);
		} catch (Throwable $e) {
			log::add(__CLASS__, 'error', $this->getHumanName() . ' : ' . $e->getMessage());
		}
	}

	public function tick($_forceSync = false) {
		if ($this->getIsEnable() != 1) {
			return;
		}
		$now = time();
		$synced = $this->synchronize($_forceSync, $now);
		$stays = $this->getCache('stays', null);
		if (!is_array($stays)) {
			return;
		}
		$result = $this->evaluate($stays, $now, $synced);
		$this->setCache('registry', $result['registry']);
		$this->setCache('initialized', 1);
		$this->publish($result['state'], $_forceSync);
		foreach ($result['fire'] as $event) {
			$this->runEvent($event);
		}
	}

	public function upcomingStays() {
		$stays = $this->getCache('stays', null);
		if (!is_array($stays)) {
			return array();
		}
		$now = time();
		$result = $this->evaluate($stays, $now, false);
		$rows = array();
		foreach ($result['stays'] as $stay) {
			$status = __('À venir', __FILE__);
			if ($now >= $stay['checkout']) {
				$status = __('Terminé', __FILE__);
			} elseif ($now >= $stay['checkin']) {
				$status = __('En cours', __FILE__);
			} elseif ($now >= $stay['prepTs']) {
				$status = __('Préparation', __FILE__);
			}
			$rows[] = array(
				'checkin' => date(self::DATE_FORMAT, $stay['checkin']),
				'checkout' => date(self::DATE_FORMAT, $stay['checkout']),
				'preparation' => date(self::DATE_FORMAT, $stay['prepTs']),
				'nights' => $stay['nights'],
				'summary' => $stay['summary'],
				'code' => $stay['code'],
				'status' => $status,
			);
		}
		return $rows;
	}

	private function evaluate(array $_stays, $_now, $_feedFresh) {
		$registry = $this->getCache('registry', array());
		return locsaisonEngine::tick($_stays, is_array($registry) ? $registry : array(), $_now, array(
			'prepHours' => (float) $this->getConfiguration('preArrivalHours', 3),
			'initialized' => ((int) $this->getCache('initialized', 0) == 1),
			'feedFresh' => $_feedFresh,
			'timezone' => date_default_timezone_get(),
		));
	}

	private function synchronize($_force, $_now) {
		$interval = max(5, (int) config::byKey('syncInterval', __CLASS__, 30)) * 60;
		if (!$_force && ($_now - (int) $this->getCache('lastSyncTry', 0)) < $interval) {
			return false;
		}
		$this->setCache('lastSyncTry', $_now);
		$sources = self::splitList($this->getConfiguration('icalUrls'), '/[\r\n]+/');
		if (count($sources) == 0) {
			$this->checkAndUpdateCmd('sync_ok', 0);
			return false;
		}
		$timezone = date_default_timezone_get();
		try {
			$calendars = array();
			foreach ($sources as $source) {
				$calendars[] = locsaisonIcal::parse(self::download($source), $timezone);
			}
		} catch (Exception $e) {
			log::add(__CLASS__, 'warning', $this->getHumanName() . ' : ' . __('synchronisation échouée, dernier calendrier connu conservé', __FILE__) . ' (' . $e->getMessage() . ')');
			$this->checkAndUpdateCmd('sync_ok', 0);
			return false;
		}
		$stays = locsaisonEngine::buildStays($calendars, array(
			'timezone' => $timezone,
			'checkinTime' => $this->getConfiguration('checkinTime', '15:00'),
			'checkoutTime' => $this->getConfiguration('checkoutTime', '11:00'),
			'ignoreKeywords' => self::splitList($this->getConfiguration('ignoreKeywords'), '/;/'),
		), $_now);
		$this->setCache('stays', $stays);
		$this->checkAndUpdateCmd('sync_ok', 1);
		$this->checkAndUpdateCmd('last_sync', date(self::DATE_FORMAT, $_now));
		log::add(__CLASS__, 'debug', $this->getHumanName() . ' : ' . count($stays) . ' ' . __('séjour(s) lu(s)', __FILE__));
		return true;
	}

	private function publish(array $_state, $_force) {
		$current = $_state['current'];
		$next = $_state['next'];
		$reference = $_state['reference'];
		$checkout = '';
		if ($current !== null) {
			$checkout = date(self::DATE_FORMAT, $current['checkout']);
		} elseif ($next !== null) {
			$checkout = date(self::DATE_FORMAT, $next['checkout']);
		}
		$values = array(
			'phase' => $_state['phase'],
			'occupied' => ($_state['phase'] == 'occupe') ? 1 : 0,
			'preparation' => ($_state['phase'] == 'preparation') ? 1 : 0,
			'next_checkin' => ($next !== null) ? date(self::DATE_FORMAT, $next['checkin']) : '',
			'next_checkout' => $checkout,
			'hours_before_checkin' => $_state['hoursBefore'],
			'nights' => ($reference !== null) ? $reference['nights'] : 0,
			'checkin_today' => $_state['checkinToday'] ? 1 : 0,
			'checkout_today' => $_state['checkoutToday'] ? 1 : 0,
			'summary' => ($reference !== null) ? $reference['summary'] : '',
			'reservation_code' => ($reference !== null) ? $reference['code'] : '',
			'phone_last4' => ($reference !== null) ? $reference['phone4'] : '',
		);
		$signature = md5(json_encode($values));
		if (!$_force && $this->getCache('publishedSignature', '') === $signature) {
			return;
		}
		$this->setCache('publishedSignature', $signature);
		foreach ($values as $logicalId => $value) {
			$this->checkAndUpdateCmd($logicalId, $value);
		}
	}

	private function runEvent(array $_event) {
		$lists = array(
			'prep' => 'actionPreArrival',
			'arrival' => 'actionArrival',
			'departure' => 'actionDeparture',
			'cancel' => 'actionDeparture',
		);
		$labels = array(
			'prep' => __('préparation avant arrivée', __FILE__),
			'arrival' => __('arrivée', __FILE__),
			'departure' => __('départ', __FILE__),
			'cancel' => __('réservation annulée ou déplacée', __FILE__),
		);
		$stay = $_event['stay'];
		log::add(__CLASS__, 'info', $this->getHumanName() . ' : ' . $labels[$_event['type']] . ' (' . date(self::DATE_FORMAT, $stay['checkin']) . ' → ' . date(self::DATE_FORMAT, $stay['checkout']) . ')');
		$tags = array(
			'#logement#' => $this->getName(),
			'#arrivee#' => date(self::DATE_FORMAT, $stay['checkin']),
			'#depart#' => date(self::DATE_FORMAT, $stay['checkout']),
			'#nuits#' => $stay['nights'],
			'#reservation#' => $stay['summary'],
			'#code#' => $stay['code'],
			'#tel4#' => $stay['phone4'],
		);
		$actions = $this->getConfiguration($lists[$_event['type']], array());
		if (!is_array($actions)) {
			return;
		}
		foreach ($actions as $action) {
			if (!is_array($action) || !isset($action['cmd']) || $action['cmd'] === '') {
				continue;
			}
			try {
				$options = array();
				if (isset($action['options']) && is_array($action['options'])) {
					foreach ($action['options'] as $key => $value) {
						$options[$key] = is_string($value) ? str_replace(array_keys($tags), array_values($tags), $value) : $value;
					}
				}
				scenarioExpression::createAndExec('action', $action['cmd'], $options);
			} catch (Throwable $e) {
				log::add(__CLASS__, 'error', $this->getHumanName() . ' : ' . __('erreur lors de l\'exécution de', __FILE__) . ' ' . $action['cmd'] . ' : ' . $e->getMessage());
			}
		}
	}
}

class locsaisonCmd extends cmd {

	public function dontRemoveCmd() {
		return true;
	}

	public function execute($_options = array()) {
		if ($this->getLogicalId() == 'refresh') {
			$this->getEqLogic()->tick(true);
		}
	}
}
