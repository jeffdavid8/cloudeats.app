(function () {
  'use strict';

  const container = document.getElementById('merchant-data-transfer');
  if (!container) return;

  const merchantId = Number(document.getElementById('merchant_id').value);
  const fileInput = document.getElementById('merchant-data-file');
  const exportButton = document.getElementById('merchant-data-export');
  const previewButton = document.getElementById('merchant-data-preview');
  const importButton = document.getElementById('merchant-data-import');
  const status = document.getElementById('merchant-data-status');
  const summary = document.getElementById('merchant-data-summary');
  let modalInitialized = false;
  let preview = null;
  let revision = 0;
  let busy = false;

  document.getElementById('merchant-data-open').addEventListener('click', () => {
    if (!modalInitialized) {
      const existing = M.Modal.getInstance(container);
      if (existing) existing.destroy();
      CloudEatsModals.init(container);
      modalInitialized = true;
    }
    CloudEatsModals.open(container.id);
  });

  function selectedSections() {
    return Array.from(container.querySelectorAll('.merchant-data-section:checked'), input => input.value);
  }

  function setStatus(message, isError) {
    status.textContent = message;
    status.className = isError ? 'red-text' : '';
  }

  function buttons() {
    exportButton.disabled = busy;
    previewButton.disabled = busy;
    importButton.disabled = busy || !preview;
  }

  function invalidate() {
    revision++;
    preview = null;
    summary.textContent = '';
    setStatus('', false);
    buttons();
  }

  container.querySelectorAll('.merchant-data-section').forEach(input => input.addEventListener('change', invalidate));
  fileInput.addEventListener('change', invalidate);

  async function request(action, payload) {
    const token = (window.mb && window.mb.csrf_token) ||
      document.querySelector('meta[name="csrf-token"]')?.content;
    if (!token) throw new Error('Security token unavailable. Refresh the page and try again.');
    const response = await fetch('/?api=neighborhub&action=' + encodeURIComponent(action), {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'Authorization': 'Bearer ' + token,
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: JSON.stringify(payload)
    });
    const result = await response.json().catch(() => {
      throw new Error('The server returned an invalid response.');
    });
    if (!response.ok || !result.success) {
      throw new Error(result.error || result.message || 'The request failed.');
    }
    return result;
  }

  async function readFile() {
    const file = fileInput.files[0];
    if (!file) throw new Error('Select a merchant JSON file first.');
    if (file.size > 5 * 1024 * 1024) throw new Error('The file exceeds the 5 MB limit.');
    try {
      return JSON.parse(await file.text());
    } catch (error) {
      throw new Error('The selected file is not valid JSON.');
    }
  }

  function imageUrls(file, sections) {
    const data = file.sections;
    const urls = [];
    if (sections.includes('general') && data.general.image_url) urls.push(data.general.image_url);
    if (sections.includes('storefront')) {
      data.storefront.images.forEach(image => urls.push(image.image_url));
    }
    if (sections.includes('menu')) {
      data.menu.products.forEach(product => {
        if (product.image_url) urls.push(product.image_url);
        product.images.forEach(image => urls.push(image.image_url));
      });
    }
    return Array.from(new Set(urls));
  }

  function checkImage(url) {
    return new Promise(resolve => {
      const image = new Image();
      const timer = setTimeout(() => finish(false), 5000);
      function finish(ok) {
        clearTimeout(timer);
        image.onload = null;
        image.onerror = null;
        resolve(ok);
      }
      image.onload = () => finish(true);
      image.onerror = () => finish(false);
      image.src = url;
    });
  }

  async function checkImages(file, sections) {
    const urls = imageUrls(file, sections);
    const googleUrls = urls.filter(value => {
      try {
        const url = new URL(value);
        return url.protocol === 'https:' && url.hostname === 'storage.googleapis.com' &&
          !url.username && !url.password && !url.port;
      } catch (error) {
        return false;
      }
    });
    const toCheck = googleUrls.slice(0, 100);
    let failed = 0;
    for (let i = 0; i < toCheck.length; i += 8) {
      const results = await Promise.all(toCheck.slice(i, i + 8).map(checkImage));
      failed += results.filter(ok => !ok).length;
    }
    const unchecked = urls.length - toCheck.length;
    return (failed ? failed + ' image URL(s) could not be loaded from this browser. ' : '') +
      (unchecked ? unchecked + ' image URL(s) were not checked. ' : '') +
      'Image files remain shared; deleting a source image may affect production.';
  }

  exportButton.addEventListener('click', async () => {
    busy = true;
    buttons();
    setStatus('Preparing download...', false);
    try {
      const result = await request('merchant_data_export', { merchant_id: merchantId, sections: selectedSections() });
      const blob = new Blob([JSON.stringify(result.file, null, 2)], { type: 'application/json' });
      const url = URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url;
      link.download = 'merchant-' + merchantId + '-data.json';
      link.click();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
      setStatus('Download prepared.', false);
    } catch (error) {
      setStatus(error.message, true);
    } finally {
      busy = false;
      buttons();
    }
  });

  previewButton.addEventListener('click', async () => {
    invalidate();
    const currentRevision = revision;
    busy = true;
    buttons();
    setStatus('Validating import...', false);
    try {
      const file = await readFile();
      const sections = selectedSections();
      const result = await request('merchant_data_preview', { merchant_id: merchantId, sections, file });
      const warning = await checkImages(file, sections);
      if (currentRevision !== revision) return;
      const s = result.summary;
      summary.textContent = 'Selected: ' + s.sections.join(', ') + '. ' +
        (sections.includes('general') ? 'Store: ' + s.current_business_name + ' -> ' + s.imported_business_name +
          '. Changed general fields: ' + (s.general_fields.join(', ') || 'none') + '. ' : '') +
        (sections.includes('storefront') ? 'The storefront draft will be replaced; the published design will not change. ' : '') +
        (sections.includes('menu') ? 'Replace ' + s.existing_menus + ' existing menu(s), mark ' +
          s.existing_products + ' existing product(s) unavailable, and import ' + s.imported_menus +
          ' menu(s) and ' + s.imported_products + ' product(s). Existing draft product references may need updating. ' : '') +
        warning;
      preview = { file, sections, token: result.preview_token };
      setStatus('Preview complete. Review the changes, download a backup, then confirm.', false);
    } catch (error) {
      if (currentRevision === revision) setStatus(error.message, true);
    } finally {
      busy = false;
      buttons();
    }
  });

  importButton.addEventListener('click', async () => {
    if (!preview) return;
    busy = true;
    buttons();
    setStatus('Importing...', false);
    try {
      const result = await request('merchant_data_import', {
        merchant_id: merchantId,
        sections: preview.sections,
        file: preview.file,
        preview_token: preview.token
      });
      invalidate();
      setStatus(result.message + ' Reload this page to see the changes.', false);
    } catch (error) {
      invalidate();
      setStatus(error.message, true);
    } finally {
      busy = false;
      buttons();
    }
  });
}());
