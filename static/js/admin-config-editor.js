(function () {
  // Translatable labels are provided by PHP (wp_localize_script) as vwsConfigEditorI18n; English fallbacks keep the editor usable without it.
  var i18n = window.vwsConfigEditorI18n || {};

  function t(key, fallback) {
    return typeof i18n[key] === 'string' && i18n[key] !== '' ? i18n[key] : fallback;
  }

  // Minimal sprintf for %s, %d and positional %1$s, %2$d placeholders.
  function format(template) {
    var args = Array.prototype.slice.call(arguments, 1);
    var auto = 0;
    return String(template).replace(/%(?:(\d+)\$)?[sd]/g, function (match, position) {
      var index = position ? parseInt(position, 10) - 1 : auto++;
      return args[index] === undefined ? '' : args[index];
    });
  }

  function parseJsonScript(container, selector, fallback) {
    var element = container.querySelector(selector);
    if (!element) {
      return fallback;
    }

    try {
      return JSON.parse(element.textContent || 'null');
    } catch (error) {
      return fallback;
    }
  }

  function isTruthy(value) {
    if (typeof value === 'boolean') {
      return value;
    }

    var normalized = String(value === undefined || value === null ? '' : value).trim().toLowerCase();
    return ['1', 'true', 'yes', 'on', 'enabled'].indexOf(normalized) !== -1;
  }

  function normalizeLineEndings(text) {
    return String(text || '').replace(/\r\n?/g, '\n');
  }

  function stripInlineComment(line) {
    var inQuotes = false;
    var quoteChar = '';
    var output = '';

    for (var index = 0; index < line.length; index += 1) {
      var character = line[index];

      if ((character === '"' || character === "'") && line[index - 1] !== '\\') {
        if (!inQuotes) {
          inQuotes = true;
          quoteChar = character;
        } else if (quoteChar === character) {
          inQuotes = false;
          quoteChar = '';
        }
      }

      if (!inQuotes && (character === ';' || character === '#')) {
        break;
      }

      output += character;
    }

    return output.trim();
  }

  function unquote(value) {
    if (!value) {
      return '';
    }

    var trimmed = value.trim();
    if ((trimmed[0] === '"' && trimmed[trimmed.length - 1] === '"') || (trimmed[0] === "'" && trimmed[trimmed.length - 1] === "'")) {
      return trimmed.slice(1, -1).replace(/\\"/g, '"').replace(/\\'/g, "'");
    }

    return trimmed;
  }

  function parseIni(text) {
    var sections = [];
    var names = Object.create(null);
    var errors = [];
    var current = null;

    normalizeLineEndings(text).split('\n').forEach(function (rawLine, lineIndex) {
      var trimmed = rawLine.trim();
      if (!trimmed || trimmed[0] === ';' || trimmed[0] === '#') {
        return;
      }

      var cleaned = stripInlineComment(rawLine);
      if (!cleaned) {
        return;
      }

      if (cleaned[0] === '[' && cleaned[cleaned.length - 1] === ']') {
        var sectionName = cleaned.slice(1, -1).trim();
        if (!sectionName) {
          errors.push(format(t('sectionNameEmpty', 'Line %d: section name is empty.'), lineIndex + 1));
          current = null;
          return;
        }

        if (names[sectionName]) {
          errors.push(format(t('sectionDuplicated', 'Line %1$d: section "%2$s" is duplicated.'), lineIndex + 1, sectionName));
          current = null;
          return;
        }

        current = { name: sectionName, data: {} };
        names[sectionName] = true;
        sections.push(current);
        return;
      }

      if (!current) {
        errors.push(format(t('parameterBeforeSection', 'Line %d: parameter found before any section header.'), lineIndex + 1));
        return;
      }

      var equalsIndex = cleaned.indexOf('=');
      if (equalsIndex === -1) {
        errors.push(format(t('expectedKeyValue', 'Line %d: expected key = value.'), lineIndex + 1));
        return;
      }

      var key = cleaned.slice(0, equalsIndex).trim();
      var value = cleaned.slice(equalsIndex + 1).trim();

      if (!key) {
        errors.push(format(t('parameterNameEmpty', 'Line %d: parameter name is empty.'), lineIndex + 1));
        return;
      }

      current.data[key] = unquote(value);
    });

    return {
      valid: errors.length === 0,
      sections: sections,
      errors: errors
    };
  }

  function serializeValue(value) {
    var stringValue = String(value === undefined || value === null ? '' : value).trim();
    if (!stringValue) {
      return '';
    }

    if (/\s|[;#=\[\]\|\/]/.test(stringValue)) {
      return '"' + stringValue.replace(/"/g, '\\"') + '"';
    }

    return stringValue;
  }

  function parseAdvancedParameters(text) {
    var result = {};
    normalizeLineEndings(text).split('\n').forEach(function (line) {
      var cleaned = stripInlineComment(line);
      if (!cleaned) {
        return;
      }

      var equalsIndex = cleaned.indexOf('=');
      if (equalsIndex === -1) {
        return;
      }

      var key = cleaned.slice(0, equalsIndex).trim();
      var value = cleaned.slice(equalsIndex + 1).trim();
      if (!key) {
        return;
      }

      result[key] = unquote(value);
    });
    return result;
  }

  function createElement(tagName, className, text) {
    var element = document.createElement(tagName);
    if (className) {
      element.className = className;
    }
    if (text !== undefined) {
      element.textContent = text;
    }
    return element;
  }

  function hasOwn(object, key) {
    return Object.prototype.hasOwnProperty.call(object, key);
  }

  function buildLineNumbers(count) {
    var lines = [];
    var total = Math.max(1, count || 1);

    for (var index = 1; index <= total; index += 1) {
      lines.push(String(index));
    }

    return lines.join('\n');
  }

  function setupCodeTextarea(textarea) {
    if (!textarea || textarea.parentNode && textarea.parentNode.classList.contains('vws-config-editor__code-shell')) {
      return null;
    }

    var shell = createElement('div', 'vws-config-editor__code-shell');
    var gutter = createElement('div', 'vws-config-editor__code-gutter');
    var lineNumbers = createElement('pre', 'vws-config-editor__code-lines');

    gutter.setAttribute('aria-hidden', 'true');
    gutter.appendChild(lineNumbers);

    textarea.classList.add('vws-config-editor__code-textarea');
    textarea.setAttribute('spellcheck', 'false');

    textarea.parentNode.insertBefore(shell, textarea);
    shell.appendChild(gutter);
    shell.appendChild(textarea);

    function syncLineNumbers() {
      var lineCount = normalizeLineEndings(textarea.value).split('\n').length;
      lineNumbers.textContent = buildLineNumbers(lineCount);
      gutter.scrollTop = textarea.scrollTop;
    }

    textarea.addEventListener('input', syncLineNumbers);
    textarea.addEventListener('scroll', function () {
      gutter.scrollTop = textarea.scrollTop;
    });

    syncLineNumbers();

    return {
      shell: shell,
      gutter: gutter,
      lineNumbers: lineNumbers,
      sync: syncLineNumbers,
    };
  }

  function initEditor(container) {
    var schema = parseJsonScript(container, '.vws-config-editor__schema', {});
    var defaultConfig = parseJsonScript(container, '.vws-config-editor__default', '');
    var textarea = container.querySelector('textarea');
    var form = container.closest('form');
    var list = container.querySelector('.vws-config-editor__list');
    var formPanel = container.querySelector('.vws-config-editor__form');
    var emptyPanel = container.querySelector('.vws-config-editor__empty');
    var message = container.querySelector('.vws-config-editor__message');
    var defaultsPanel = container.querySelector('.vws-config-editor__defaults');
    var statusCard = container.querySelector('.vws-config-editor__summary-card--status');
    var summaryStatus = container.querySelector('[data-summary="status"]');
    var summaryNote = container.querySelector('[data-summary="note"]');
    var summaryCount = container.querySelector('[data-summary="count"]');
    var codeEditor = setupCodeTextarea(textarea);
    var restorePrompt = createElement('div', 'vws-config-editor__restore-prompt');
    var restoreText = createElement('span', 'vws-config-editor__restore-text', t('defaultLoaded', 'Default configuration loaded below. Save Settings to keep it, or continue editing before saving.'));
    var knownFields = {};
    var state = {
      sections: [],
      activeIndex: -1,
      activePanel: container.getAttribute('data-valid') === '1' ? 'visual' : 'code'
    };

    restorePrompt.hidden = true;
    restorePrompt.appendChild(restoreText);
    if (form) {
      var restoreSubmit = createElement('button', 'button button-primary', t('saveSettings', 'Save Settings'));
      restoreSubmit.type = 'submit';
      restorePrompt.appendChild(restoreSubmit);
    }
    if (defaultsPanel && defaultsPanel.parentNode) {
      defaultsPanel.parentNode.insertBefore(restorePrompt, defaultsPanel.nextSibling);
    }

    (schema.fields || []).forEach(function (field) {
      knownFields[field.key] = true;
    });

    function showMessage(text, type) {
      if (!text) {
        message.hidden = true;
        message.textContent = '';
        message.className = 'vws-config-editor__message';
        return;
      }

      message.hidden = false;
      message.textContent = text;
      message.className = 'vws-config-editor__message is-' + type;
    }

    function toggleRestorePrompt(isVisible) {
      restorePrompt.hidden = !isVisible;
    }

    function getUnknownText(section) {
      return Object.keys(section.data).filter(function (key) {
        return !knownFields[key];
      }).map(function (key) {
        return key + ' = ' + section.data[key];
      }).join('\n');
    }

    function setUnknownText(section, text) {
      Object.keys(section.data).forEach(function (key) {
        if (!knownFields[key]) {
          delete section.data[key];
        }
      });

      var parsed = parseAdvancedParameters(text);
      Object.keys(parsed).forEach(function (key) {
        if (!knownFields[key]) {
          section.data[key] = parsed[key];
        }
      });
    }

    function isSectionEnabled(section) {
      if (!section || !section.data) {
        return false;
      }

      if (hasOwn(section.data, 'disabled') && isTruthy(section.data.disabled)) {
        return false;
      }

      if (!hasOwn(section.data, 'enabled')) {
        return true;
      }

      return isTruthy(section.data.enabled);
    }

    function serializeSections() {
      return state.sections.map(function (section) {
        var lines = ['[' + section.name + ']'];

        (schema.fields || []).forEach(function (field) {
          var value = section.data[field.key];
          if (field.input === 'checkbox') {
            if (value === undefined || value === null || value === '') {
              return;
            }
            lines.push(field.key + ' = ' + (isTruthy(value) ? 'true' : 'false'));
            return;
          }

          if (value === undefined || value === null || String(value).trim() === '') {
            return;
          }

          lines.push(field.key + ' = ' + serializeValue(value));
        });

        Object.keys(section.data).forEach(function (key) {
          if (knownFields[key]) {
            return;
          }
          var value = section.data[key];
          if (value === undefined || value === null || String(value).trim() === '') {
            return;
          }
          lines.push(key + ' = ' + serializeValue(value));
        });

        return lines.join('\n');
      }).join('\n\n');
    }

    function updateSummary(text) {
      var parsed = parseIni(text);
      var hasText = String(text || '').trim() !== '';
      var isValid = !hasText || parsed.valid;
      var count = isValid ? parsed.sections.length : 0;
      var activeCount = isValid ? parsed.sections.filter(isSectionEnabled).length : 0;
      var label = count === 1 ? schema.entity_singular : schema.entity_plural;

      statusCard.classList.toggle('is-valid', isValid);
      statusCard.classList.toggle('is-invalid', !isValid);
      summaryStatus.textContent = isValid ? t('validConfiguration', 'Valid configuration') : t('configurationNeedsAttention', 'Configuration needs attention');
      summaryNote.textContent = isValid ? t('syntaxValid', 'Syntax is valid and ready to save.') : (parsed.errors[0] || t('syntaxErrors', 'Code contains INI syntax errors.'));
      summaryCount.textContent = count + ' ' + label + (count && activeCount !== count ? ' (' + format(t('activeCount', '%d active'), activeCount) + ')' : '');

      return parsed;
    }

    function syncTextareaFromState() {
      textarea.value = serializeSections();
      updateSummary(textarea.value);
      if (codeEditor) {
        codeEditor.sync();
      }
    }

    function renderList() {
      list.innerHTML = '';

      if (!state.sections.length) {
        var emptyItem = createElement('li', 'vws-config-editor__list-empty', format(t('noneConfigured', 'No %s configured yet.'), schema.entity_plural));
        list.appendChild(emptyItem);
        return;
      }

      state.sections.forEach(function (section, index) {
        var item = createElement('li', 'vws-config-editor__list-item' + (index === state.activeIndex ? ' is-active' : ''));
        var main = createElement('button', 'vws-config-editor__list-select button-link');
        main.type = 'button';
        main.textContent = section.name;
        main.addEventListener('click', function () {
          state.activeIndex = index;
          renderList();
          renderForm();
        });

        if (!isSectionEnabled(section)) {
          main.appendChild(createElement('span', 'vws-config-editor__status-badge', t('disabled', 'Disabled')));
        }

        var actions = createElement('div', 'vws-config-editor__list-actions');
        var upButton = createElement('button', 'button button-small', t('up', 'Up'));
        upButton.type = 'button';
        upButton.disabled = index === 0;
        upButton.addEventListener('click', function () {
          var swap = state.sections[index - 1];
          state.sections[index - 1] = state.sections[index];
          state.sections[index] = swap;
          state.activeIndex = index - 1;
          syncTextareaFromState();
          renderList();
          renderForm();
        });

        var downButton = createElement('button', 'button button-small', t('down', 'Down'));
        downButton.type = 'button';
        downButton.disabled = index === state.sections.length - 1;
        downButton.addEventListener('click', function () {
          var swap = state.sections[index + 1];
          state.sections[index + 1] = state.sections[index];
          state.sections[index] = swap;
          state.activeIndex = index + 1;
          syncTextareaFromState();
          renderList();
          renderForm();
        });

        var removeButton = createElement('button', 'button button-small', t('remove', 'Remove'));
        removeButton.type = 'button';
        removeButton.addEventListener('click', function () {
          if (!window.confirm(format(t('confirmRemove', 'Remove "%s"?'), section.name))) {
            return;
          }

          state.sections.splice(index, 1);
          if (!state.sections.length) {
            state.activeIndex = -1;
          } else if (state.activeIndex >= state.sections.length) {
            state.activeIndex = state.sections.length - 1;
          }
          syncTextareaFromState();
          renderList();
          renderForm();
          showMessage(format(t('removed', 'Removed %1$s "%2$s". Save changes to persist it.'), schema.entity_singular, section.name), 'success');
        });

        actions.appendChild(upButton);
        actions.appendChild(downButton);
        actions.appendChild(removeButton);

        item.appendChild(main);
        item.appendChild(actions);
        list.appendChild(item);
      });
    }

    function fieldValue(section, field) {
      var key = field.key;
      if (!hasOwn(section.data, key)) {
        return field.default_value === undefined || field.default_value === null ? '' : String(field.default_value);
      }

      return section.data[key] === undefined || section.data[key] === null ? '' : String(section.data[key]);
    }

    function updateFieldValue(section, field, value) {
      if (field.input === 'checkbox') {
        section.data[field.key] = value ? 'true' : 'false';
        return;
      }

      if (value === undefined || value === null || String(value).trim() === '') {
        delete section.data[field.key];
        return;
      }

      section.data[field.key] = String(value);
    }

    function renderFieldControl(section, field) {
      var control;
      if (field.input === 'textarea') {
        control = createElement('textarea', 'large-text');
        control.rows = 3;
        control.value = fieldValue(section, field);
        control.addEventListener('input', function () {
          updateFieldValue(section, field, control.value);
          syncTextareaFromState();
        });
        return control;
      }

      if (field.input === 'select') {
        control = createElement('select');
        (field.options || []).forEach(function (optionData) {
          var option = createElement('option');
          option.value = optionData.value;
          option.textContent = optionData.label;
          if (fieldValue(section, field) === String(optionData.value)) {
            option.selected = true;
          }
          control.appendChild(option);
        });
        control.addEventListener('change', function () {
          updateFieldValue(section, field, control.value);
          syncTextareaFromState();
        });
        return control;
      }

      if (field.input === 'checkbox') {
        control = createElement('input');
        control.type = 'checkbox';
        control.checked = isTruthy(fieldValue(section, field));
        control.addEventListener('change', function () {
          updateFieldValue(section, field, control.checked);
          syncTextareaFromState();
        });
        return control;
      }

      control = createElement('input', 'regular-text');
      control.type = 'text';
      control.value = fieldValue(section, field);
      control.addEventListener('input', function () {
        updateFieldValue(section, field, control.value);
        syncTextareaFromState();
      });
      return control;
    }

    function renderForm() {
      formPanel.innerHTML = '';

      if (state.activeIndex < 0 || !state.sections[state.activeIndex]) {
        emptyPanel.hidden = false;
        formPanel.hidden = true;
        return;
      }

      emptyPanel.hidden = true;
      formPanel.hidden = false;

      var section = state.sections[state.activeIndex];
      var heading = createElement('div', 'vws-config-editor__panel-heading');
      heading.appendChild(createElement('h4', '', section.name));
      formPanel.appendChild(heading);

      var formGrid = createElement('div', 'vws-config-editor__grid');

      var nameGroup = createElement('div', 'vws-config-editor__field');
      var nameLabel = createElement('label', '', schema.section_label);
      var nameInput = createElement('input', 'large-text');
      nameInput.type = 'text';
      nameInput.placeholder = schema.section_placeholder || '';
      nameInput.value = section.name;
      nameInput.addEventListener('input', function () {
        section.name = nameInput.value || schema.section_placeholder || t('untitled', 'Untitled');
        syncTextareaFromState();
        renderList();
        heading.querySelector('h4').textContent = section.name;
      });
      nameGroup.appendChild(nameLabel);
      nameGroup.appendChild(nameInput);
      if (schema.section_help) {
        nameGroup.appendChild(createElement('p', 'description', schema.section_help));
      }
      formGrid.appendChild(nameGroup);

      (schema.fields || []).forEach(function (field) {
        var group = createElement('div', 'vws-config-editor__field');
        var label = createElement('label', '', field.label);
        var control = renderFieldControl(section, field);
        group.appendChild(label);
        if (field.input === 'checkbox') {
          var checkboxWrap = createElement('label', 'vws-config-editor__checkbox');
          checkboxWrap.appendChild(control);
          checkboxWrap.appendChild(createElement('span', '', field.description || '')); 
          group.appendChild(checkboxWrap);
        } else {
          group.appendChild(control);
          if (field.description) {
            group.appendChild(createElement('p', 'description', field.description));
          }
        }
        formGrid.appendChild(group);
      });

      var advancedGroup = createElement('div', 'vws-config-editor__field vws-config-editor__field--full');
      advancedGroup.appendChild(createElement('label', '', t('advancedParameters', 'Advanced parameters')));
      var advancedTextarea = createElement('textarea', 'large-text code');
      advancedTextarea.rows = 4;
      advancedTextarea.placeholder = 'key = value\nlegacy_key = true';
      advancedTextarea.value = getUnknownText(section);
      advancedTextarea.addEventListener('input', function () {
        setUnknownText(section, advancedTextarea.value);
        syncTextareaFromState();
      });
      advancedGroup.appendChild(advancedTextarea);
      advancedGroup.appendChild(createElement('p', 'description', t('advancedHelp', 'Use this area for legacy or uncommon parameters that are not listed in the visual form. One key = value pair per line.')));
      formGrid.appendChild(advancedGroup);

      formPanel.appendChild(formGrid);
    }

    function uniqueName(baseName) {
      var base = baseName || t('newItem', 'New Item');
      var attempt = base;
      var suffix = 2;
      while (state.sections.some(function (section) { return section.name === attempt; })) {
        attempt = base + ' ' + suffix;
        suffix += 1;
      }
      return attempt;
    }

    function loadFromCode(showErrors) {
      var parsed = updateSummary(textarea.value);
      if (String(textarea.value || '').trim() && !parsed.valid) {
        if (showErrors) {
          showMessage(parsed.errors[0] || t('syntaxInvalid', 'Configuration syntax is invalid.'), 'error');
        }
        return false;
      }

      state.sections = parsed.sections.length ? parsed.sections : [];
      state.activeIndex = state.sections.length ? 0 : -1;
      renderList();
      renderForm();
      if (showErrors) {
        showMessage('', 'info');
      }
      return true;
    }

    function switchPanel(target) {
      if (target === 'visual' && !loadFromCode(true)) {
        target = 'code';
      }

      state.activePanel = target;
      container.querySelectorAll('[data-panel-target]').forEach(function (button) {
        button.classList.toggle('is-active', button.getAttribute('data-panel-target') === target);
      });
      container.querySelectorAll('[data-panel]').forEach(function (panel) {
        var active = panel.getAttribute('data-panel') === target;
        panel.hidden = !active;
        panel.classList.toggle('is-active', active);
      });
    }

    container.querySelector('[data-action="add-item"]').addEventListener('click', function () {
      var newSection = {
        name: uniqueName(schema.section_placeholder || format(t('newEntity', 'New %s'), schema.entity_singular)),
        data: Object.assign({}, schema.new_item_defaults || {})
      };
      state.sections.push(newSection);
      state.activeIndex = state.sections.length - 1;
      syncTextareaFromState();
      renderList();
      renderForm();
      showMessage(format(t('added', 'Added new %s. Save changes to persist it.'), schema.entity_singular), 'success');
    });

    container.querySelector('[data-action="toggle-default"]').addEventListener('click', function () {
      var pre = container.querySelector('.vws-config-editor__default-code');
      var button = this;
      pre.hidden = !pre.hidden;
      button.textContent = pre.hidden ? t('view', 'View') : t('hide', 'Hide');
    });

    container.querySelector('[data-action="restore-default"]').addEventListener('click', function () {
      if (!window.confirm(t('confirmRestore', 'Restore the default configuration text for this section?'))) {
        return;
      }

      textarea.value = String(defaultConfig || '');
      if (codeEditor) {
        codeEditor.sync();
      }
      loadFromCode(false);
      switchPanel('visual');
      showMessage(t('restored', 'Default configuration restored. Save changes to keep it.'), 'success');
      toggleRestorePrompt(true);
    });

    container.querySelectorAll('[data-panel-target]').forEach(function (button) {
      button.addEventListener('click', function () {
        switchPanel(button.getAttribute('data-panel-target'));
      });
    });

    textarea.addEventListener('input', function () {
      updateSummary(textarea.value);
      if (codeEditor) {
        codeEditor.sync();
      }
    });

    loadFromCode(false);
    switchPanel(state.activePanel);
    if (container.getAttribute('data-valid') !== '1') {
      showMessage(t('visualDisabled', 'The current code contains syntax issues, so Visual mode stays disabled until the code is valid again.'), 'error');
    }
  }

  function init() {
    document.querySelectorAll('.vws-config-editor').forEach(initEditor);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();