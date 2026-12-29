/* The editor interface of the three blocks of La Volta. Editor only; no build. Values are block attributes. */
(function (wp, texts) {
    'use strict';

    var el = wp.element.createElement;
    var Button = wp.components.Button;
    var TextControl = wp.components.TextControl;
    var TextareaControl = wp.components.TextareaControl;
    var MediaUpload = wp.blockEditor.MediaUpload;
    var MediaUploadCheck = wp.blockEditor.MediaUploadCheck;

    function Thumb(props) {
        var media = wp.data.useSelect(function (select) {
            return select('core').getMedia(props.id, { context: 'view' });
        }, [props.id]);
        var sizes = media && media.media_details && media.media_details.sizes;
        var url = sizes && sizes.thumbnail ? sizes.thumbnail.source_url : media && media.source_url;
        return el('span', { style: { display: 'inline-block', margin: '0 8px 8px 0' } },
            url ? el('img', { src: url, alt: media.alt_text || '', width: 96, height: 72, style: { objectFit: 'cover' } }) : '#' + props.id);
    }

    function chooser(label, value, multiple, onSelect) {
        return el(MediaUploadCheck, null, el(MediaUpload, {
            allowedTypes: ['image'],
            multiple: multiple ? 'add' : false,
            value: value,
            onSelect: onSelect,
            render: function (slot) {
                return el(Button, { variant: 'secondary', onClick: slot.open }, label);
            }
        }));
    }

    function register(name, title, edit) {
        wp.blocks.registerBlockType(name, {
            apiVersion: 3,
            title: title,
            category: 'lavolta',
            edit: function (props) {
                return el('div', wp.blockEditor.useBlockProps(), el('p', null, el('strong', null, title)), edit(props.attributes, props.setAttributes));
            },
            save: function () {
                return null;
            }
        });
    }

    register('lavolta/photos', texts.photos, function (attributes, set) {
        var ids = attributes.ids || [];
        return el('div', null,
            ids.map(function (id, i) {
                return el('span', { key: id, style: { display: 'inline-block', verticalAlign: 'top' } },
                    el(Thumb, { id: id }),
                    el('br'),
                    el(Button, { size: 'small', label: texts.up, disabled: i === 0, onClick: function () { set({ ids: move(ids, i, -1) }); } }, '←'),
                    el(Button, { size: 'small', label: texts.down, disabled: i === ids.length - 1, onClick: function () { set({ ids: move(ids, i, 1) }); } }, '→'),
                    el(Button, { size: 'small', label: texts.remove, isDestructive: true, onClick: function () { set({ ids: without(ids, i) }); } }, '×'));
            }),
            el('p', null, chooser(texts.choosePhotos, ids, true, function (chosen) {
                set({ ids: chosen.map(function (m) { return m.id; }).slice(0, Number(texts.maxPhotos)) });
            })));
    });

    function move(list, i, step) {
        var copy = list.slice();
        copy.splice(i + step, 0, copy.splice(i, 1)[0]);
        return copy;
    }

    function without(list, i) {
        return list.filter(function (unused, n) { return n !== i; });
    }

    /* A list of records: fields is [[key, label, type]] where type is "text", "long", "number" or "photo". */
    function records(fields, max) {
        return function (attributes, set) {
            var items = attributes.items || [];
            function change(i, key, value) {
                set({ items: items.map(function (item, n) {
                    if (n !== i) { return item; }
                    var copy = Object.assign({}, item);
                    if (value === '' || value === null) { delete copy[key]; } else { copy[key] = value; }
                    return copy;
                }) });
            }
            function field(item, i, spec) {
                var key = spec[0];
                if (spec[2] === 'photo') {
                    return el('p', { key: key },
                        item.photo ? el(Thumb, { id: item.photo }) : null,
                        chooser(texts.choosePhoto, item.photo, false, function (m) { change(i, key, m.id); }),
                        item.photo ? el(Button, { variant: 'tertiary', onClick: function () { change(i, key, null); } }, texts.removePhoto) : null);
                }
                return el(spec[2] === 'long' ? TextareaControl : TextControl, {
                    key: key,
                    label: spec[1],
                    type: spec[2] === 'number' ? 'number' : undefined,
                    value: item[key] === undefined ? '' : String(item[key]),
                    onChange: function (value) {
                        change(i, key, spec[2] === 'number' ? (value === '' ? null : Math.max(0, parseInt(value, 10) || 0)) : value);
                    },
                    __nextHasNoMarginBottom: true,
                    __next40pxDefaultSize: true
                });
            }
            return el('div', null,
                items.map(function (item, i) {
                    return el('fieldset', { key: i, style: { border: '1px solid #ccc', padding: '8px 12px', marginBottom: '8px' } },
                        el('legend', null, String(i + 1)),
                        fields.map(function (spec) { return field(item, i, spec); }),
                        el(Button, { size: 'small', disabled: i === 0, onClick: function () { set({ items: move(items, i, -1) }); } }, texts.up),
                        el(Button, { size: 'small', disabled: i === items.length - 1, onClick: function () { set({ items: move(items, i, 1) }); } }, texts.down),
                        el(Button, { size: 'small', isDestructive: true, onClick: function () { set({ items: without(items, i) }); } }, texts.remove));
                }),
                el(Button, { variant: 'secondary', disabled: items.length >= Number(max), onClick: function () { set({ items: items.concat([{}]) }); } }, texts.add));
        };
    }

    register('lavolta/services', texts.services, records([['name', texts.name, 'text'], ['text', texts.text, 'long']], texts.maxServices));
    register('lavolta/places', texts.places, records([
        ['name', texts.name, 'text'], ['where', texts.where, 'text'], ['activity', texts.activity, 'text'], ['text', texts.text, 'long'],
        ['minutes', texts.minutes, 'number'], ['km', texts.km, 'number'], ['photo', '', 'photo']
    ], texts.maxPlaces));
}(window.wp, window.lavoltaBlocks));
