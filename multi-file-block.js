(function (wp) {
  const { __ } = wp.i18n;
  const { registerBlockType } = wp.blocks;
  const { MediaPlaceholder, InspectorControls } = wp.blockEditor || wp.editor;
  const { PanelBody, ToggleControl, SelectControl, Button } = wp.components;
  const { createElement: el, Fragment, useState, useEffect } = wp.element;

  function toArray(items) {
    return Array.isArray(items) ? items : items ? [items] : [];
  }

  function extFrom(f) {
    const src = f?.filename || f?.url || '';
    const raw = src.split('?')[0].split('#')[0];
    const ext = raw.includes('.') ? raw.split('.').pop().toLowerCase() : '';
    if (ext === 'jpeg') return 'jpg';
    if (['doc', 'docx'].includes(ext)) return 'doc';
    if (['xls', 'xlsx'].includes(ext)) return 'xls';
    if (['ppt', 'pptx'].includes(ext)) return 'ppt';
    return ext || 'file';
  }

  function normalizeMedia(items) {
    return toArray(items)
      .map((m) => {
        const url = m?.url || '';
        const title =
          m?.title ||
          m?.filename ||
          m?.name ||
          (url ? url.split('/').pop() : '');
        const filename = m?.filename || (url ? url.split('/').pop() : '');
        return { id: m?.id || 0, url, title, filename };
      })
      .filter((f) => !!f.url);
  }

  function dedupeByIdUrl(list) {
    const seen = new Set();
    const out = [];
    for (const f of list) {
      const key = (f.id && String(f.id)) || f.url;
      if (!key) continue;
      if (seen.has(key)) continue;
      seen.add(key);
      out.push(f);
    }
    return out;
  }

  registerBlockType('mfb/multi-file', {
    title: __('Multi File', 'mfb'),
    icon: 'portfolio',
    category: 'widgets',
    attributes: {
      files: { type: 'array', default: [] },
      showIcons: { type: 'boolean', default: true },
      showSize: { type: 'boolean', default: true },
      showCount: { type: 'boolean', default: true },
      listStyle: { type: 'string', default: 'ul' },
    },
    description: __(
      'Select or upload multiple files at once and display as a download list.',
      'mfb'
    ),
    supports: {
      align: true,
      spacing: { margin: true, padding: true },
    },
    edit: (props) => {
      const { attributes, setAttributes, className } = props;
      const {
        files = [],
        showIcons = true,
        showSize = true,
        showCount = true,
        listStyle = 'ul',
      } = attributes;

      const [lastMovedKey, setLastMovedKey] = useState(null);

      const onSelect = (items) => {
        const next = dedupeByIdUrl([...files, ...normalizeMedia(items)]);
        setAttributes({ files: next });
      };

      const onRemove = (index) => {
        const next = [...files];
        next.splice(index, 1);
        setAttributes({ files: next });
      };

      const moveFile = (fromIndex, toIndex) => {
        if (toIndex < 0 || toIndex >= files.length) return; // έξω από όρια

        const next = [...files];
        const [moved] = next.splice(fromIndex, 1);
        next.splice(toIndex, 0, moved);
        setAttributes({ files: next });

        // Φτιάχνουμε ένα "κλειδί" που είναι σταθερό για αυτό το αρχείο
        const key = moved?.id || moved?.url || moved?.filename || null;

        setLastMovedKey(key);
      };

      // ΝΕΟ: καθαρίζουμε το "τελευταίο μετακινημένο" μετά από 500ms
      useEffect(() => {
        if (!lastMovedKey) return;
        const t = setTimeout(() => setLastMovedKey(null), 500);
        return () => clearTimeout(t);
      }, [lastMovedKey]);

      const listTag = listStyle === 'ol' ? 'ol' : 'ul';

      return el(
        Fragment,
        null,
        el(
          InspectorControls,
          null,
          el(
            PanelBody,
            { title: __('List settings', 'mfb'), initialOpen: true },
            el(SelectControl, {
              label: __('List style', 'mfb'),
              value: listStyle,
              options: [
                { label: __('Bulleted (ul)', 'mfb'), value: 'ul' },
                { label: __('Numbered (ol)', 'mfb'), value: 'ol' },
              ],
              onChange: (value) => setAttributes({ listStyle: value }),
            }),
            el(ToggleControl, {
              label: __('Show filetype icons', 'mfb'),
              checked: !!showIcons,
              onChange: (val) => setAttributes({ showIcons: !!val }),
            }),
            el(ToggleControl, {
              label: __('Show file sizes (front-end)', 'mfb'),
              checked: !!showSize,
              onChange: (val) => setAttributes({ showSize: !!val }),
            }),
            el(ToggleControl, {
              label: __('Show download counter (Greek)', 'mfb'),
              checked: !!showCount,
              onChange: (val) => setAttributes({ showCount: !!val }),
            })
          )
        ),

        files.length
          ? el(
              'div',
              { className },
              el(
                'div',
                { className: 'mfb-selected' },
                el(
                  listTag,
                  { className: 'mfb-list' },
                  files.map((f, i) => {
                    // Σταθερό key για React
                    const key = f?.id || f?.url || f?.filename || i;

                    // Ελέγχουμε αν αυτό είναι το τελευταίο μετακινημένο αρχείο
                    const isMoved =
                      !!lastMovedKey &&
                      (f?.id === lastMovedKey ||
                        f?.url === lastMovedKey ||
                        f?.filename === lastMovedKey);

                    return el(
                      'li',
                      {
                        key,
                        className:
                          'mfb-item' + (isMoved ? ' mfb-item--moved' : ''),
                      },
                      // --- ICON ---
                      showIcons
                        ? el(
                            'span',
                            {
                              className: 'mfb-icon mfb-ext-' + extFrom(f),
                              'aria-hidden': true,
                            },
                            (extFrom(f) || 'FILE').toUpperCase()
                          )
                        : null,

                      // --- TEXT ---
                      el(
                        'div',
                        { className: 'mfb-text' },
                        el(
                          'span',
                          { className: 'mfb-title' },
                          f.title || f.filename
                        ),
                        el(
                          'div',
                          { className: 'mfb-size' },
                          __(
                            '(μέγεθος & λήψεις εμφανίζονται στο frontend)',
                            'mfb'
                          )
                        )
                      ),

                      // --- ACTION BUTTONS (UP / DOWN / REMOVE) ---
                      el(
                        'div',
                        { className: 'mfb-actions' },
                        // Up
                        el(
                          Button,
                          {
                            onClick: () => moveFile(i, i - 1),
                            disabled: i === 0,
                            label: __('Move up', 'mfb'),
                            variant: 'tertiary',
                          },
                          '↑'
                        ),
                        // Down
                        el(
                          Button,
                          {
                            onClick: () => moveFile(i, i + 1),
                            disabled: i === files.length - 1,
                            label: __('Move down', 'mfb'),
                            variant: 'tertiary',
                          },
                          '↓'
                        ),
                        // Remove
                        el(
                          Button,
                          {
                            isDestructive: true,
                            variant: 'tertiary',
                            onClick: () => onRemove(i),
                            className: 'mfb-remove',
                          },
                          __('Remove', 'mfb')
                        )
                      )
                    );
                  })
                ),
                el(
                  'div',
                  { className: 'mfb-controls' },
                  el(
                    Button,
                    {
                      variant: 'secondary',
                      onClick: () => setAttributes({ files: [] }),
                    },
                    __('Clear all', 'mfb')
                  ),
                  el(MediaPlaceholder, {
                    multiple: true,
                    labels: { title: __('Add more files', 'mfb') },
                    onSelect,
                  })
                )
              )
            )
          : el(MediaPlaceholder, {
              multiple: true,
              labels: {
                title: __('Select or upload multiple files', 'mfb'),
                instructions: __(
                  'Choose several files at once from the Media Library or drag & drop here.',
                  'mfb'
                ),
              },
              onSelect,
            })
      );
    },

    save: () => null,
  });
})(window.wp);
