(function (wp) {
  'use strict';

  const { __ } = wp.i18n;
  const { registerBlockType } = wp.blocks;
  const { MediaPlaceholder, InspectorControls } = wp.blockEditor || wp.editor;

  const { PanelBody, ToggleControl, Button, TextControl } = wp.components;

  const { arrowDown, arrowUp, file, trash } = wp.icons;

  const { createElement: el, Fragment } = wp.element;

  function toArray(items) {
    if (Array.isArray(items)) {
      return items;
    }

    return items ? [items] : [];
  }

  function getFilenameFromUrl(url) {
    if (!url || typeof url !== 'string') {
      return '';
    }

    const cleanUrl = url.split('?')[0].split('#')[0];
    const parts = cleanUrl.split('/');

    try {
      return decodeURIComponent(parts.pop() || '');
    } catch (error) {
      return parts.pop() || '';
    }
  }

  function normalizeTitleValue(value) {
    if (typeof value === 'string') {
      return value;
    }

    /*
     * Depending on the Media Library response,
     * title can sometimes be an object with rendered/raw values.
     */
    if (value && typeof value === 'object') {
      if (typeof value.raw === 'string') {
        return value.raw;
      }

      if (typeof value.rendered === 'string') {
        const temporaryElement = document.createElement('textarea');
        temporaryElement.innerHTML = value.rendered;

        return temporaryElement.value;
      }
    }

    return '';
  }

  function normalizeMedia(items) {
    return toArray(items)
      .map(function (media) {
        if (!media || !media.url) {
          return null;
        }

        const filename =
          media.filename || media.name || getFilenameFromUrl(media.url);

        const mediaTitle = normalizeTitleValue(media.title);

        return {
          id: Number(media.id) || 0,
          url: media.url,
          title: mediaTitle || filename,
          filename: filename,
        };
      })
      .filter(Boolean);
  }

  function getUniqueFileKey(file) {
    if (file && Number(file.id)) {
      return 'id:' + Number(file.id);
    }

    return 'url:' + String(file && file.url ? file.url : '');
  }

  function mergeUniqueFiles(existingFiles, newFiles) {
    const seen = new Set();

    return existingFiles.concat(newFiles).filter(function (file) {
      const key = getUniqueFileKey(file);

      if (!key || seen.has(key)) {
        return false;
      }

      seen.add(key);
      return true;
    });
  }

  function getExtension(file) {
    const source = (file && file.filename) || (file && file.url) || '';

    const cleanSource = source.split('?')[0].split('#')[0];
    const dotPosition = cleanSource.lastIndexOf('.');

    let extension =
      dotPosition >= 0
        ? cleanSource.substring(dotPosition + 1).toLowerCase()
        : '';

    const extensionMap = {
      docx: 'doc',
      xlsx: 'xls',
      pptx: 'ppt',
      jpeg: 'jpg',
    };

    if (extensionMap[extension]) {
      extension = extensionMap[extension];
    }

    return extension || 'file';
  }

  registerBlockType('mfb/multi-file', {
    title: __('Πολλαπλά αρχεία', 'mfb'),
    description: __(
      'Επιλογή πολλών αρχείων με προσαρμοσμένο τίτλο και σειρά εμφάνισης.',
      'mfb',
    ),
    icon: file,
    category: 'widgets',

    attributes: {
      files: {
        type: 'array',
        default: [],
      },
      showIcons: {
        type: 'boolean',
        default: true,
      },
      showSize: {
        type: 'boolean',
        default: true,
      },
      showCount: {
        type: 'boolean',
        default: true,
      },
    },

    supports: {
      align: true,
      spacing: {
        margin: true,
        padding: true,
      },
    },

    edit: function (props) {
      const { attributes, setAttributes, className } = props;

      const files = Array.isArray(attributes.files) ? attributes.files : [];

      const showIcons =
        typeof attributes.showIcons === 'boolean' ? attributes.showIcons : true;

      const showSize =
        typeof attributes.showSize === 'boolean' ? attributes.showSize : true;

      const showCount =
        typeof attributes.showCount === 'boolean' ? attributes.showCount : true;

      function updateFiles(nextFiles) {
        setAttributes({
          files: nextFiles,
        });
      }

      function onSelect(items) {
        const selectedFiles = normalizeMedia(items);

        updateFiles(mergeUniqueFiles(files, selectedFiles));
      }

      function updateFileTitle(index, newTitle) {
        const nextFiles = files.map(function (file, fileIndex) {
          if (fileIndex !== index) {
            return file;
          }

          return Object.assign({}, file, {
            title: newTitle,
          });
        });

        updateFiles(nextFiles);
      }

      function restoreOriginalTitle(index) {
        const file = files[index];

        if (!file) {
          return;
        }

        const fallbackTitle =
          file.filename || getFilenameFromUrl(file.url) || 'Αρχείο';

        updateFileTitle(index, fallbackTitle);
      }

      function removeFile(index) {
        updateFiles(
          files.filter(function (file, fileIndex) {
            return fileIndex !== index;
          }),
        );
      }

      function moveFile(index, direction) {
        const destinationIndex = index + direction;

        if (destinationIndex < 0 || destinationIndex >= files.length) {
          return;
        }

        const nextFiles = files.slice();
        const movedFile = nextFiles.splice(index, 1)[0];

        nextFiles.splice(destinationIndex, 0, movedFile);

        updateFiles(nextFiles);
      }

      function clearAllFiles() {
        updateFiles([]);
      }

      const inspector = el(
        InspectorControls,
        null,
        el(
          PanelBody,
          {
            title: __('Ρυθμίσεις αρχείων', 'mfb'),
            initialOpen: true,
          },
          el(ToggleControl, {
            label: __('Εμφάνιση εικονιδίων', 'mfb'),
            checked: showIcons,
            onChange: function (value) {
              setAttributes({
                showIcons: Boolean(value),
              });
            },
          }),
          el(ToggleControl, {
            label: __('Εμφάνιση μεγέθους αρχείου', 'mfb'),
            checked: showSize,
            onChange: function (value) {
              setAttributes({
                showSize: Boolean(value),
              });
            },
          }),
          el(ToggleControl, {
            label: __('Εμφάνιση μετρητή λήψεων', 'mfb'),
            checked: showCount,
            onChange: function (value) {
              setAttributes({
                showCount: Boolean(value),
              });
            },
          }),
        ),
      );

      if (!files.length) {
        return el(
          Fragment,
          null,
          inspector,
          el(MediaPlaceholder, {
            multiple: true,
            onSelect: onSelect,
            labels: {
              title: __('Επιλογή ή μεταφόρτωση αρχείων', 'mfb'),
              instructions: __(
                'Επίλεξε πολλά αρχεία από τη Βιβλιοθήκη Πολυμέσων ή ανέβασέ τα ταυτόχρονα.',
                'mfb',
              ),
            },
          }),
        );
      }

      return el(
        Fragment,
        null,
        inspector,

        el(
          'div',
          {
            className: (className || '') + ' mfb-editor',
          },

          el(
            'div',
            {
              className: 'mfb-editor-heading',
            },
            el('strong', null, __('Επιλεγμένα αρχεία', 'mfb')),
            el(
              'span',
              {
                className: 'mfb-editor-file-count',
              },
              files.length === 1
                ? __('1 αρχείο', 'mfb')
                : files.length + ' ' + __('αρχεία', 'mfb'),
            ),
          ),

          el(
            'ul',
            {
              className: 'mfb-list mfb-editor-list',
            },

            files.map(function (file, index) {
              const extension = getExtension(file);
              const fileTitle =
                typeof file.title === 'string' ? file.title : '';

              return el(
                'li',
                {
                  className: 'mfb-item mfb-editor-item',
                  key: getUniqueFileKey(file) + ':' + index,
                },

                el(
                  'div',
                  {
                    className: 'mfb-editor-file-main',
                  },

                  showIcons
                    ? el(
                        'span',
                        {
                          className: 'mfb-icon mfb-ext-' + extension,
                          'aria-hidden': true,
                        },
                        extension.toUpperCase(),
                      )
                    : null,

                  el(
                    'div',
                    {
                      className: 'mfb-editor-title-area',
                    },

                    el(TextControl, {
                      label: __('Τίτλος αρχείου', 'mfb'),
                      value: fileTitle,
                      placeholder:
                        file.filename || __('Γράψε έναν τίτλο', 'mfb'),
                      onChange: function (value) {
                        updateFileTitle(index, value);
                      },
                      help: __(
                        'Αλλάζει μόνο τον τίτλο που εμφανίζεται στη σελίδα.',
                        'mfb',
                      ),
                      __nextHasNoMarginBottom: true,
                    }),

                    el(
                      'div',
                      {
                        className: 'mfb-editor-original-name',
                      },
                      el(
                        'span',
                        null,
                        __('Αρχικό αρχείο:', 'mfb') +
                          ' ' +
                          (file.filename ||
                            getFilenameFromUrl(file.url) ||
                            '—'),
                      ),

                      el(
                        Button,
                        {
                          variant: 'link',
                          onClick: function () {
                            restoreOriginalTitle(index);
                          },
                          className: 'mfb-restore-title',
                        },
                        __('Επαναφορά αρχικού τίτλου', 'mfb'),
                      ),
                    ),
                  ),
                ),

                el(
                  'div',
                  {
                    className: 'mfb-editor-actions',
                  },

                  el(Button, {
                    icon: arrowUp,
                    label: __('Μετακίνηση επάνω', 'mfb'),
                    title: __('Μετακίνηση επάνω', 'mfb'),
                    variant: 'secondary',
                    disabled: index === 0,
                    onClick: function () {
                      moveFile(index, -1);
                    },
                  }),

                  el(Button, {
                    icon: arrowDown,
                    label: __('Μετακίνηση κάτω', 'mfb'),
                    title: __('Μετακίνηση κάτω', 'mfb'),
                    variant: 'secondary',
                    disabled: index === files.length - 1,
                    onClick: function () {
                      moveFile(index, 1);
                    },
                  }),

                  el(Button, {
                    icon: trash,
                    label: __('Αφαίρεση αρχείου', 'mfb'),
                    title: __('Αφαίρεση αρχείου', 'mfb'),
                    isDestructive: true,
                    variant: 'secondary',
                    onClick: function () {
                      removeFile(index);
                    },
                  }),
                ),
              );
            }),
          ),

          el(
            'div',
            {
              className: 'mfb-controls',
            },

            el(MediaPlaceholder, {
              multiple: true,
              onSelect: onSelect,
              labels: {
                title: __('Προσθήκη περισσότερων αρχείων', 'mfb'),
                instructions: __(
                  'Τα νέα αρχεία θα προστεθούν στο τέλος της υπάρχουσας λίστας.',
                  'mfb',
                ),
              },
            }),

            el(
              Button,
              {
                variant: 'secondary',
                isDestructive: true,
                onClick: clearAllFiles,
              },
              __('Αφαίρεση όλων', 'mfb'),
            ),
          ),
        ),
      );
    },

    save: function () {
      return null;
    },
  });
})(window.wp);
