  </div>
  <!-- /.content-wrapper -->

  <footer class="main-footer text-sm">
    <strong>Copyright &copy; <?php echo date('Y'); ?> <a href="#" class="text-gold">IBIFF INDIA</a>.</strong>
    All rights reserved.
    <div class="float-right d-none d-sm-inline-block">
      <b>Version</b> 1.0.0
    </div>
  </footer>
</div>
<!-- ./wrapper -->

<!-- jQuery -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>
<!-- Bootstrap 4 -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>
<!-- AdminLTE App -->
<script src="https://cdn.jsdelivr.net/npm/admin-lte@3.2/dist/js/adminlte.min.js"></script>

<!-- If there are any custom scripts they can be appended here -->
<script>
(function() {
  function formatBytes(bytes) {
    if (!bytes || bytes <= 0) return '0 B';
    var units = ['B', 'KB', 'MB', 'GB'];
    var i = Math.floor(Math.log(bytes) / Math.log(1024));
    i = Math.min(i, units.length - 1);
    return (bytes / Math.pow(1024, i)).toFixed(i > 1 ? 2 : 0) + ' ' + units[i];
  }

  document.addEventListener('DOMContentLoaded', function() {
    var forms = document.querySelectorAll('form[data-upload-progress="true"]');
    forms.forEach(function(form) {
      form.addEventListener('submit', function(e) {
        // Check if any file input actually has files; if none and not forced, let normal submit happen or still use XHR
        var fileInputs = form.querySelectorAll('input[type="file"]');
        var hasFiles = false;
        fileInputs.forEach(function(input) {
          if (input.files && input.files.length > 0) {
            hasFiles = true;
          }
        });
        if (!hasFiles) {
          return; // Normal fast submit when no files are being uploaded
        }

        e.preventDefault();

        var progressBox = form.querySelector('.upload-progress-box');
        if (!progressBox) {
          progressBox = document.createElement('div');
          progressBox.className = 'upload-progress-box mt-3 mb-3 p-3 bg-light border rounded';
          progressBox.innerHTML =
            '<div class="d-flex justify-content-between align-items-center mb-1">' +
              '<span class="upload-status-text font-weight-bold text-dark small"><i class="fas fa-cloud-upload-alt text-warning mr-1"></i> Preparing upload...</span>' +
              '<span class="upload-stats-text text-muted small">0%</span>' +
            '</div>' +
            '<div class="progress" style="height: 22px; border-radius: 6px;">' +
              '<div class="progress-bar progress-bar-striped progress-bar-animated bg-warning text-dark font-weight-bold" role="progressbar" style="width: 0%;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100">0%</div>' +
            '</div>' +
            '<div class="upload-error-box alert alert-danger mt-2 mb-0 py-2 small d-none"></div>';

          var anchor = form.querySelector('.upload-progress-anchor');
          if (anchor) {
            anchor.appendChild(progressBox);
          } else {
            var submitBtn = form.querySelector('button[type="submit"]');
            if (submitBtn && submitBtn.parentNode) {
              submitBtn.parentNode.insertBefore(progressBox, submitBtn);
            } else {
              form.appendChild(progressBox);
            }
          }
        }

        progressBox.classList.remove('d-none');
        var bar = progressBox.querySelector('.progress-bar');
        var statusText = progressBox.querySelector('.upload-status-text');
        var statsText = progressBox.querySelector('.upload-stats-text');
        var errorBox = progressBox.querySelector('.upload-error-box');
        errorBox.classList.add('d-none');
        errorBox.textContent = '';

        bar.className = 'progress-bar progress-bar-striped progress-bar-animated bg-warning text-dark font-weight-bold';
        bar.style.width = '0%';
        bar.textContent = '0%';

        var submitBtns = form.querySelectorAll('button[type="submit"], input[type="submit"]');
        submitBtns.forEach(function(btn) { btn.disabled = true; });

        var formData = new FormData(form);
        formData.append('ajax_upload', '1');

        var xhr = new XMLHttpRequest();
        xhr.open(form.getAttribute('method') || 'POST', form.getAttribute('action') || window.location.href, true);
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

        xhr.upload.onprogress = function(evt) {
          if (evt.lengthComputable) {
            var percent = Math.round((evt.loaded / evt.total) * 100);
            bar.style.width = percent + '%';
            bar.setAttribute('aria-valuenow', percent);
            bar.textContent = percent + '%';
            statsText.textContent = formatBytes(evt.loaded) + ' / ' + formatBytes(evt.total);
            if (percent < 100) {
              statusText.innerHTML = '<i class="fas fa-spinner fa-spin text-warning mr-1"></i> Uploading files...';
            } else {
              statusText.innerHTML = '<i class="fas fa-cog fa-spin text-info mr-1"></i> Processing &amp; saving on server...';
            }
          }
        };

        xhr.onload = function() {
          submitBtns.forEach(function(btn) { btn.disabled = false; });
          if (xhr.status >= 200 && xhr.status < 300) {
            var res = null;
            try {
              res = JSON.parse(xhr.responseText);
            } catch (err) {
              res = null;
            }

            if (res && typeof res.success !== 'undefined') {
              if (res.success) {
                bar.className = 'progress-bar bg-success text-white font-weight-bold';
                bar.style.width = '100%';
                bar.textContent = '100% Complete';
                statusText.innerHTML = '<i class="fas fa-check-circle text-success mr-1"></i> ' + (res.message || 'Saved successfully! Redirecting...');
                setTimeout(function() {
                  window.location.href = res.redirect || window.location.href;
                }, 400);
              } else {
                bar.className = 'progress-bar bg-danger text-white font-weight-bold';
                statusText.innerHTML = '<i class="fas fa-exclamation-triangle text-danger mr-1"></i> Upload failed';
                errorBox.textContent = res.error || 'An error occurred while saving.';
                errorBox.classList.remove('d-none');
              }
            } else {
              // Fallback for non-JSON HTML response
              document.open();
              document.write(xhr.responseText);
              document.close();
            }
          } else {
            bar.className = 'progress-bar bg-danger text-white font-weight-bold';
            statusText.innerHTML = '<i class="fas fa-times-circle text-danger mr-1"></i> Server error (' + xhr.status + ')';
            errorBox.textContent = 'Upload failed with HTTP status ' + xhr.status + '. Check file size limits or try fewer files.';
            errorBox.classList.remove('d-none');
          }
        };

        xhr.onerror = function() {
          submitBtns.forEach(function(btn) { btn.disabled = false; });
          bar.className = 'progress-bar bg-danger text-white font-weight-bold';
          statusText.innerHTML = '<i class="fas fa-wifi text-danger mr-1"></i> Network error';
          errorBox.textContent = 'Network connection lost during upload. Please try again.';
          errorBox.classList.remove('d-none');
        };

        xhr.send(formData);
      });
    });
  });
})();
</script>
</body>
</html>
