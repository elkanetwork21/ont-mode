// Autofill form Terminal Uji saat memilih perangkat tersimpan.
(function () {
  var sel = document.getElementById('term-device');
  if (!sel) return;
  var devices = {};
  Array.prototype.forEach.call(sel.options, function (o) {
    if (o.value !== '0') {
      devices[o.value] = {
        host: o.getAttribute('data-host') || '',
        port: o.getAttribute('data-port') || '23',
        user: o.getAttribute('data-user') || '',
        profile: o.getAttribute('data-profile') || '0'
      };
    }
  });
  sel.addEventListener('change', function () {
    var f = sel.form;
    var d = devices[sel.value];
    if (!d || !f) return;
    if (f.host) f.host.value = d.host;
    if (f.port) f.port.value = d.port;
    if (f.username) f.username.value = d.user;
    if (f.password) f.password.value = '';
    if (f.profile_id) f.profile_id.value = d.profile;
  });
})();
