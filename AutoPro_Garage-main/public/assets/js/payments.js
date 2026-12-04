/* Payment workspace interactions: receiving-account details, proof upload preview,
   receiving-account form toggles and verification rejection reasons. CSP-safe (external file). */
(function () {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const setHidden = (el, hidden) => { if (el) el.hidden = !!hidden; };

  /* ---------------- Manual payment submission form ---------------- */
  const form = $('form[data-payment-form]');
  if (form) {
    const selectMethod = $('#payment_method_id');
    const detailsBox = $('#method_details_box');
    const boxAccount = $('#method_box_account');
    const boxName = $('#method_box_name');
    const boxInstructions = $('#method_box_instructions');
    const proofInput = $('#proof');
    const proofRequired = $('#proof_required_asterisk');
    const refRequired = $('#ref_required_asterisk');
    const txRefInput = $('#transaction_reference');
    const previewBox = $('#image_preview_box');
    const previewImg = $('#image_preview');
    const dropZone = $('#drop_zone');
    const fileSelectedInfo = $('#file_selected_info');
    const selectedFileName = $('#selected_file_name');
    const selectedFileSize = $('#selected_file_size');
    const btnRemoveFile = $('#btn_remove_file');
    const amountInput = $('#amount');
    const btnPayFull = $('#btn_pay_full');
    const btnPayHalf = $('#btn_pay_half');
    const isAmharic = document.documentElement.lang === 'am';
    const label = name => form.getAttribute('data-label-' + name) || '';

    if (btnPayFull && amountInput && btnPayFull.dataset.balance) {
      btnPayFull.addEventListener('click', () => { amountInput.value = btnPayFull.dataset.balance; });
    }
    if (btnPayHalf && amountInput && btnPayHalf.dataset.balance) {
      btnPayHalf.addEventListener('click', () => { amountInput.value = btnPayHalf.dataset.balance; });
    }

    const appendAccountLine = (container, text, value, suffix = '') => {
      const row = document.createElement('div');
      row.append(document.createTextNode(text + ' '));
      if (value) {
        const strong = document.createElement('strong');
        strong.className = 'mono pay-account-number';
        strong.textContent = value;
        row.append(strong);
      }
      if (suffix) {
        const note = document.createElement('span');
        note.className = 'muted small';
        note.textContent = suffix;
        row.append(note);
      }
      container.append(row);
    };

    function updateMethodDetails() {
      if (!selectMethod || !selectMethod.value) { setHidden(detailsBox, true); return; }
      const opt = selectMethod.selectedOptions[0];
      if (!opt) return;

      const type = opt.getAttribute('data-type');
      const accNum = (opt.getAttribute('data-account-number') || '').trim();
      const phone = (opt.getAttribute('data-phone') || '').trim();
      const merchant = (opt.getAttribute('data-merchant') || '').trim();
      const till = (opt.getAttribute('data-till') || '').trim();
      const branch = (opt.getAttribute('data-branch') || '').trim();
      const accName = (opt.getAttribute('data-account-name') || '').trim();
      const inst = isAmharic
        ? (opt.getAttribute('data-instructions-am') || opt.getAttribute('data-instructions') || '')
        : (opt.getAttribute('data-instructions') || '');
      const reqRef = opt.getAttribute('data-requires-ref') === '1';
      const reqProof = opt.getAttribute('data-requires-proof') === '1';

      boxAccount.textContent = '';
      if (accNum) {
        const suffix = branch ? (' (' + label('branch') + branch + ')') : '';
        appendAccountLine(boxAccount, label('bank'), accNum, suffix);
      }
      if (merchant) {
        appendAccountLine(boxAccount, label('merchant'), merchant);
      }
      if (till) {
        appendAccountLine(boxAccount, label('till'), till);
      }
      if (phone && phone !== accNum) {
        appendAccountLine(boxAccount, label('mobile'), phone);
      }
      if (!accNum && !merchant && !till && !phone && type === 'cash') {
        boxAccount.textContent = label('cash');
      } else if (!accNum && !merchant && !till && !phone) {
        boxAccount.textContent = label('cash');
      }

      boxName.textContent = '';
      if (accName) {
        boxName.append(document.createTextNode(label('account-holder') + ' '));
        const holderStrong = document.createElement('strong');
        holderStrong.textContent = accName;
        boxName.append(holderStrong);
      }
      boxInstructions.textContent = inst || form.getAttribute('data-default-instructions') || '';
      setHidden(detailsBox, false);
      setHidden(proofRequired, !reqProof);
      if (proofInput) proofInput.required = reqProof;
      setHidden(refRequired, !reqRef);
      if (txRefInput) txRefInput.required = reqRef;
    }

    if (selectMethod) {
      selectMethod.addEventListener('change', updateMethodDetails);
      updateMethodDetails();
    }

    function handleFiles(file) {
      if (!file) return;
      if (selectedFileName) selectedFileName.textContent = file.name;
      if (selectedFileSize) selectedFileSize.textContent = (file.size / 1024 / 1024).toFixed(2) + ' MB';
      setHidden(fileSelectedInfo, false);

      if (file.type.indexOf('image/') === 0 && previewImg) {
        const reader = new FileReader();
        reader.onload = e => {
          previewImg.src = e.target.result;
          setHidden(previewBox, false);
        };
        reader.readAsDataURL(file);
      } else {
        setHidden(previewBox, true);
      }
    }

    if (dropZone && proofInput) {
      dropZone.addEventListener('click', () => proofInput.click());
      ['dragenter', 'dragover'].forEach(name => {
        dropZone.addEventListener(name, e => {
          e.preventDefault();
          e.stopPropagation();
          dropZone.classList.add('is-dragover');
        }, false);
      });
      ['dragleave', 'drop'].forEach(name => {
        dropZone.addEventListener(name, e => {
          e.preventDefault();
          e.stopPropagation();
          dropZone.classList.remove('is-dragover');
        }, false);
      });
      dropZone.addEventListener('drop', e => {
        const files = e.dataTransfer && e.dataTransfer.files;
        if (files && files.length > 0) {
          proofInput.files = files;
          handleFiles(files[0]);
        }
      });
      proofInput.addEventListener('change', function () {
        if (this.files && this.files.length > 0) handleFiles(this.files[0]);
      });
    }

    if (btnRemoveFile && proofInput) {
      btnRemoveFile.addEventListener('click', () => {
        proofInput.value = '';
        setHidden(fileSelectedInfo, true);
        setHidden(previewBox, true);
      });
    }
  }

  /* ---------------- Receiving-account form (methods.php) ---------------- */
  const typeSelect = $('#type');
  const bankRow = $('#bank_fields_row');
  const mobileRow = $('#mobile_fields_row');
  if (typeSelect && (bankRow || mobileRow)) {
    const applyType = () => {
      const value = typeSelect.value;
      setHidden(bankRow, value !== 'bank');
      setHidden(mobileRow, !(value === 'mobile_money' || value === 'other'));
    };
    typeSelect.addEventListener('change', applyType);
    applyType();
  }

  $$('.toggle-mask-btn[data-id]').forEach(btn => {
    btn.addEventListener('click', () => {
      const id = btn.dataset.id;
      const mask = document.getElementById('mask_' + id);
      const raw = document.getElementById('raw_' + id);
      if (!mask || !raw) return;
      const showRaw = mask.hidden;
      setHidden(mask, showRaw);
      setHidden(raw, !showRaw);
      btn.textContent = showRaw ? '🔒' : '👁';
      btn.setAttribute('aria-label', showRaw ? 'Hide account number' : 'Show account number');
      btn.setAttribute('aria-pressed', String(showRaw));
    });
  });

  /* ---------------- Verification rejection reasons (verification.php) ---------------- */
  const rejectionReason = $('#rejection_reason');
  const customWrapper = $('#custom_reason_wrapper');
  const customReason = $('#custom_rejection_reason');
  if (rejectionReason && customWrapper && customReason) {
    const applyReason = () => {
      const custom = rejectionReason.value === 'other';
      setHidden(customWrapper, !custom);
      customReason.required = custom;
    };
    rejectionReason.addEventListener('change', applyReason);
    applyReason();
  }

  /* ---------------- Collection share bars (reports.php) ---------------- */
  $$('.rpt-bar-fill[data-pct]').forEach(bar => {
    const pct = Number(bar.dataset.pct);
    if (Number.isFinite(pct)) bar.style.width = Math.max(0, Math.min(100, pct)) + '%';
  });
})();
