'use strict';
/* Image-to-PDF: browser normalizes each selected image to JPEG via canvas,
   user can reorder/remove, then the ordered JPEGs are submitted to the server
   which embeds them into a real PDF. Without JS, direct JPEG upload still works. */
(function () {
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      if (!window.confirm(f.getAttribute('data-confirm'))) ev.preventDefault();
    });
  });

  var form = document.getElementById('image-pdf-form');
  if (!form) return;
  var input = document.getElementById('image-input');
  var list = document.getElementById('image-list');
  var quality = document.getElementById('jpeg-quality');
  var qualityVal = document.getElementById('jpeg-quality-val');
  var items = []; // {file, url}

  if (quality) quality.addEventListener('input', function () { qualityVal.textContent = quality.value; });

  function render() {
    list.innerHTML = '';
    items.forEach(function (item, idx) {
      var row = document.createElement('div');
      row.className = 'img-item';
      var img = document.createElement('img');
      img.src = item.url; img.alt = '';
      var label = document.createElement('span');
      label.className = 'grow';
      label.textContent = (idx + 1) + '. ' + item.file.name + ' (' + Math.round(item.file.size / 1024) + ' KB)';
      row.appendChild(img); row.appendChild(label);
      [['↑', 'Move up', function () { if (idx > 0) { items.splice(idx - 1, 0, items.splice(idx, 1)[0]); render(); } }],
       ['↓', 'Move down', function () { if (idx < items.length - 1) { items.splice(idx + 1, 0, items.splice(idx, 1)[0]); render(); } }],
       ['✕', 'Remove', function () { URL.revokeObjectURL(item.url); items.splice(idx, 1); render(); }]]
        .forEach(function (spec) {
          var b = document.createElement('button');
          b.type = 'button'; b.className = 'btn small ghost'; b.textContent = spec[0];
          b.setAttribute('aria-label', spec[1] + ' ' + item.file.name);
          b.addEventListener('click', spec[2]);
          row.appendChild(b);
        });
      list.appendChild(row);
    });
    if (items.length) {
      var p = document.createElement('p');
      p.className = 'muted';
      p.textContent = items.length + ' image(s) → ' + items.length + ' page(s), in the order shown.';
      list.appendChild(p);
    }
  }

  input.addEventListener('change', function () {
    Array.prototype.forEach.call(input.files, function (file) {
      items.push({ file: file, url: URL.createObjectURL(file) });
    });
    render();
  });

  function toJpeg(file, q) {
    return new Promise(function (resolve, reject) {
      if (file.type === 'image/jpeg') { resolve(file); return; }
      var url = URL.createObjectURL(file);
      var img = new Image();
      img.onload = function () {
        var canvas = document.createElement('canvas');
        canvas.width = img.naturalWidth; canvas.height = img.naturalHeight;
        var ctx = canvas.getContext('2d');
        ctx.fillStyle = '#ffffff'; // JPEG has no transparency
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(img, 0, 0);
        URL.revokeObjectURL(url);
        canvas.toBlob(function (blob) {
          if (!blob) { reject(new Error('Could not convert ' + file.name)); return; }
          resolve(new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }));
        }, 'image/jpeg', q);
      };
      img.onerror = function () { URL.revokeObjectURL(url); reject(new Error('Your browser could not decode ' + file.name)); };
      img.src = url;
    });
  }

  var converting = false;
  form.addEventListener('submit', function (ev) {
    if (converting || !items.length) return; // second submit (after conversion) goes through
    ev.preventDefault();
    converting = true;
    var q = quality ? Number(quality.value) / 100 : 0.88;
    Promise.all(items.map(function (item) { return toJpeg(item.file, q); }))
      .then(function (jpegs) {
        var dt = new DataTransfer();
        jpegs.forEach(function (f) { dt.items.add(f); });
        input.files = dt.files;
        form.submit();
      })
      .catch(function (err) {
        converting = false;
        window.alert(err.message + '. Please remove that image or use JPEG/PNG/WebP/GIF files.');
      });
  });
})();
