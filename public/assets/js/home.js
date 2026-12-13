/* Passenger home: passengers stepper for the quick search. */
(function () {
  var input = document.getElementById('n');
  var out = document.getElementById('n-out');
  if (!input || !out) { return; }
  var max = parseInt(input.dataset.max, 10) || 6;
  document.querySelectorAll('.hm-stepper button').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var v = Math.min(max, Math.max(1, parseInt(input.value, 10) + parseInt(btn.dataset.step, 10)));
      input.value = v;
      out.textContent = v;
    });
  });
})();
