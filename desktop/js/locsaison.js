var locsaisonActionTypes = ['actionPreArrival', 'actionArrival', 'actionDeparture']
var locsaisonAjaxUrl = 'plugins/locsaison/core/ajax/locsaison.ajax.php'

$('#table_cmd').sortable({
  axis: 'y',
  cursor: 'move',
  items: '.cmd',
  placeholder: 'ui-state-highlight',
  tolerance: 'intersect',
  forcePlaceholderSize: true
})

function locsaisonAlert(_message, _level) {
  $('#div_alert').showAlert({ message: _message, level: _level })
}

function locsaisonAjax(_data, _success) {
  $.ajax({
    type: 'POST',
    url: locsaisonAjaxUrl,
    data: _data,
    dataType: 'json',
    global: false,
    error: function (request, status, error) {
      locsaisonAlert(error || status, 'danger')
    },
    success: function (data) {
      if (data.state != 'ok') {
        locsaisonAlert(data.result, 'danger')
        return
      }
      _success(data.result)
    }
  })
}

function addCmdToTable(_cmd) {
  if (!isset(_cmd)) {
    var _cmd = { configuration: {} }
  }
  if (!isset(_cmd.configuration)) {
    _cmd.configuration = {}
  }
  var tr = '<tr class="cmd" data-cmd_id="' + init(_cmd.id) + '">'
  tr += '<td class="hidden-xs">'
  tr += '<span class="cmdAttr" data-l1key="id"></span>'
  tr += '</td>'
  tr += '<td>'
  tr += '<div class="input-group">'
  tr += '<input class="cmdAttr form-control input-sm roundedLeft" data-l1key="name" placeholder="{{Nom de la commande}}">'
  tr += '<span class="input-group-btn"><a class="cmdAction btn btn-sm btn-default" data-l1key="chooseIcon" title="{{Choisir une icône}}"><i class="fas fa-icons"></i></a></span>'
  tr += '<span class="cmdAttr input-group-addon roundedRight" data-l1key="display" data-l2key="icon" style="font-size:19px;padding:0 5px 0 0!important;"></span>'
  tr += '</div>'
  tr += '</td>'
  tr += '<td>'
  tr += '<span class="type" type="' + init(_cmd.type) + '">' + jeedom.cmd.availableType() + '</span>'
  tr += '<span class="subType" subType="' + init(_cmd.subType) + '"></span>'
  tr += '</td>'
  tr += '<td>'
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isVisible" checked/>{{Afficher}}</label> '
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isHistorized"/>{{Historiser}}</label> '
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="display" data-l2key="invertBinary"/>{{Inverser}}</label> '
  tr += '</td>'
  tr += '<td>'
  tr += '<span class="cmdAttr" data-l1key="htmlstate"></span>'
  tr += '</td>'
  tr += '<td>'
  if (is_numeric(_cmd.id)) {
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="configure"><i class="fas fa-cogs"></i></a> '
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="test"><i class="fas fa-rss"></i> {{Tester}}</a>'
  }
  tr += '</td>'
  tr += '</tr>'
  $('#table_cmd tbody').append(tr)
  var row = $('#table_cmd tbody tr').last()
  row.setValues(_cmd, '.cmdAttr')
  jeedom.cmd.changeType(row, init(_cmd.subType))
}

function addAction(_action, _type) {
  var div = '<div class="' + _type + '">'
  div += '<div class="form-group">'
  div += '<label class="col-sm-1 control-label">{{Action}}</label>'
  div += '<div class="col-sm-5">'
  div += '<div class="input-group">'
  div += '<span class="input-group-btn">'
  div += '<a class="btn btn-default bt_removeAction roundedLeft" data-type="' + _type + '"><i class="fas fa-minus-circle"></i></a>'
  div += '</span>'
  div += '<input class="expressionAttr form-control cmdAction" data-l1key="cmd" data-type="' + _type + '" />'
  div += '<span class="input-group-btn">'
  div += '<a class="btn btn-default listAction" data-type="' + _type + '" title="{{Sélectionner un mot-clé}}"><i class="fas fa-tasks"></i></a>'
  div += '<a class="btn btn-default listCmdAction roundedRight" data-type="' + _type + '" title="{{Sélectionner une commande}}"><i class="fas fa-list-alt"></i></a>'
  div += '</span>'
  div += '</div>'
  div += '</div>'
  div += '<div class="col-sm-6 actionOptions">'
  div += jeedom.cmd.displayActionOption(init(_action.cmd, ''), _action.options)
  div += '</div>'
  div += '</div>'
  div += '</div>'
  $('#div_' + _type).append(div)
  $('#div_' + _type + ' .' + _type).last().setValues(_action, '.expressionAttr')
}

function locsaisonRefreshOptions(_input) {
  var type = _input.attr('data-type')
  jeedom.cmd.displayActionOption(_input.value(), '', function (html) {
    _input.closest('.' + type).find('.actionOptions').html(html)
  })
}

$('.addAction').off('click').on('click', function () {
  addAction({}, $(this).attr('data-type'))
})

$('body').off('click', '.bt_removeAction').on('click', '.bt_removeAction', function () {
  $(this).closest('.' + $(this).attr('data-type')).remove()
})

$('body').off('click', '.listCmdAction').on('click', '.listCmdAction', function () {
  var type = $(this).attr('data-type')
  var el = $(this).closest('.' + type).find('.expressionAttr[data-l1key=cmd]')
  jeedom.cmd.getSelectModal({ cmd: { type: 'action' } }, function (result) {
    el.value(result.human)
    locsaisonRefreshOptions(el)
  })
})

$('body').off('click', '.listAction').on('click', '.listAction', function () {
  var type = $(this).attr('data-type')
  var el = $(this).closest('.' + type).find('.expressionAttr[data-l1key=cmd]')
  jeedom.getSelectActionModal({}, function (result) {
    el.value(result.human)
    locsaisonRefreshOptions(el)
  })
})

$('body').off('focusout', '.cmdAction.expressionAttr[data-l1key=cmd]').on('focusout', '.cmdAction.expressionAttr[data-l1key=cmd]', function () {
  var type = $(this).attr('data-type')
  var expression = $(this).closest('.' + type).getValues('.expressionAttr')
  var el = $(this)
  jeedom.cmd.displayActionOption(el.value(), init(expression[0].options), function (html) {
    el.closest('.' + type).find('.actionOptions').html(html)
  })
})

function saveEqLogic(_eqLogic) {
  if (!isset(_eqLogic.configuration)) {
    _eqLogic.configuration = {}
  }
  for (var i in locsaisonActionTypes) {
    var type = locsaisonActionTypes[i]
    _eqLogic.configuration[type] = $('#div_' + type + ' .' + type).getValues('.expressionAttr')
  }
  return _eqLogic
}

function printEqLogic(_eqLogic) {
  for (var i in locsaisonActionTypes) {
    var type = locsaisonActionTypes[i]
    $('#div_' + type).empty()
    if (isset(_eqLogic.configuration) && isset(_eqLogic.configuration[type])) {
      for (var j in _eqLogic.configuration[type]) {
        addAction(_eqLogic.configuration[type][j], type)
      }
    }
  }
  $('#table_locsaisonStays tbody').empty()
  $('#span_locsaisonSync').empty()
  if (is_numeric(_eqLogic.id)) {
    locsaisonAjax({ action: 'stays', id: _eqLogic.id }, locsaisonPrintStays)
  }
}

function locsaisonPrintStays(_result) {
  var tbody = $('#table_locsaisonStays tbody').empty()
  var columns = ['preparation', 'checkin', 'checkout', 'nights', 'summary', 'code', 'status']
  for (var i in _result.stays) {
    var tr = $('<tr>')
    for (var j in columns) {
      tr.append($('<td>').text(_result.stays[i][columns[j]]))
    }
    tbody.append(tr)
  }
  if (_result.stays.length == 0) {
    tbody.append($('<tr>').append($('<td colspan="7" class="text-center">').text('{{Aucun séjour connu}}')))
  }
  var label = (_result.syncOk == 1) ? '{{Dernière synchronisation réussie}}' : '{{Synchronisation en échec ou jamais faite}}'
  $('#span_locsaisonSync').text(label + (_result.lastSync ? ' : ' + _result.lastSync : ''))
}

$('#bt_locsaisonSync').off('click').on('click', function () {
  var id = $('.eqLogicAttr[data-l1key=id]').value()
  if (!is_numeric(id)) {
    locsaisonAlert('{{Sauvegardez le logement avant de synchroniser}}', 'warning')
    return
  }
  locsaisonAjax({ action: 'sync', id: id }, function (result) {
    locsaisonPrintStays(result)
    locsaisonAlert('{{Synchronisation terminée}}', 'success')
  })
})

$('#bt_locsaisonDemo').off('click').on('click', function () {
  locsaisonAjax({
    action: 'demo',
    arrival: $('#in_locsaisonDemoArrival').value(),
    duration: $('#in_locsaisonDemoDuration').value()
  }, function (result) {
    locsaisonAlert('{{Fichier créé}} : ' + result.file + ' ({{arrivée}} ' + result.checkin + ', {{départ}} ' + result.checkout + ')', 'success')
  })
})
