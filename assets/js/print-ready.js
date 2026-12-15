(function () {
  'use strict';
  document.addEventListener('click', function (event) {
    var button = event.target.closest('[data-bap-print-document]');
    if (!button) return;
    event.preventDefault();
    button.disabled = true;
    var pending = [];
    if (document.fonts && document.fonts.ready) pending.push(document.fonts.ready);
    document.querySelectorAll('.bap-print-letterhead img').forEach(function (image) {
      if (!image.complete) pending.push(new Promise(function (resolve) {
        image.addEventListener('load', resolve, {once:true});
        image.addEventListener('error', resolve, {once:true});
      }));
    });
    Promise.race([Promise.all(pending), new Promise(function (resolve) { setTimeout(resolve, 8000); })]).then(function () {
      button.disabled = false;
      window.print();
    });
  });
}());
