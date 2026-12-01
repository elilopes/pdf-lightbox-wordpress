(function (blocks, element, components, blockEditor) {
    'use strict';

    const el = element.createElement;
    const Fragment = element.Fragment;
    const __ = window.wp.i18n.__;
    const InspectorControls = blockEditor.InspectorControls;
    const MediaUpload = blockEditor.MediaUpload;
    const MediaUploadCheck = blockEditor.MediaUploadCheck;
    const PanelBody = components.PanelBody;
    const TextControl = components.TextControl;
    const ToggleControl = components.ToggleControl;
    const RangeControl = components.RangeControl;
    const SelectControl = components.SelectControl;
    const Button = components.Button;

    blocks.registerBlockType('pdf-smart-viewer/viewer', {
        title: __('PDF Smart Viewer', 'pdf-smart-viewer'),
        icon: 'media-document',
        category: 'widgets',
        attributes: {
            id: { type: 'number', default: 0 },
            url: { type: 'string', default: '' },
            title: { type: 'string', default: __('Visualizar PDF', 'pdf-smart-viewer') },
            button: { type: 'string', default: 'yes' },
            comments: { type: 'string', default: 'yes' },
            download: { type: 'string', default: 'yes' },
            ai: { type: 'string', default: 'yes' },
            qrcode: { type: 'string', default: 'yes' },
            height: { type: 'number', default: 700 },
            width: { type: 'string', default: '100%' }
        },

        edit: function (props) {
            const a = props.attributes;
            const set = props.setAttributes;
            const selected = a.id ? __('PDF selecionado na biblioteca de mídia.', 'pdf-smart-viewer') : __('Nenhum PDF selecionado.', 'pdf-smart-viewer');

            return el(Fragment, {},
                el(InspectorControls, {},
                    el(PanelBody, { title: __('Documento', 'pdf-smart-viewer'), initialOpen: true },
                        el(MediaUploadCheck, {},
                            el(MediaUpload, {
                                onSelect: function (media) {
                                    set({ id: media.id, url: media.url || '' });
                                },
                                allowedTypes: ['application/pdf'],
                                value: a.id,
                                render: function (obj) {
                                    return el('div', {},
                                        el(Button, { variant: 'secondary', onClick: obj.open },
                                            a.id ? __('Trocar PDF', 'pdf-smart-viewer') : __('Selecionar PDF da biblioteca', 'pdf-smart-viewer')
                                        ),
                                        el('p', { className: 'description' }, selected),
                                        a.id ? el(Button, {
                                            variant: 'link',
                                            isDestructive: true,
                                            onClick: function () { set({ id: 0, url: '' }); }
                                        }, __('Remover PDF', 'pdf-smart-viewer')) : null
                                    );
                                }
                            })
                        ),
                        el(TextControl, {
                            label: __('URL do PDF (alternativa)', 'pdf-smart-viewer'),
                            type: 'url',
                            value: a.url,
                            help: __('Use um endereço público se o PDF não estiver na biblioteca de mídia.', 'pdf-smart-viewer'),
                            onChange: function (value) { set({ url: value, id: 0 }); }
                        }),
                        el(TextControl, {
                            label: __('Texto do botão ou link', 'pdf-smart-viewer'),
                            value: a.title,
                            onChange: function (value) { set({ title: value }); }
                        }),
                        el(SelectControl, {
                            label: __('Apresentação', 'pdf-smart-viewer'),
                            value: a.button,
                            options: [
                                { label: __('Botão de abertura', 'pdf-smart-viewer'), value: 'yes' },
                                { label: __('Link de texto', 'pdf-smart-viewer'), value: 'no' }
                            ],
                            onChange: function (value) { set({ button: value }); }
                        })
                    ),
                    el(PanelBody, { title: __('Recursos do visualizador', 'pdf-smart-viewer'), initialOpen: true },
                        el(ToggleControl, {
                            label: __('Comentários e respostas', 'pdf-smart-viewer'),
                            checked: a.comments === 'yes',
                            onChange: function (value) { set({ comments: value ? 'yes' : 'no' }); }
                        }),
                        el(ToggleControl, {
                            label: __('Permitir download', 'pdf-smart-viewer'),
                            checked: a.download === 'yes',
                            onChange: function (value) { set({ download: value ? 'yes' : 'no' }); }
                        }),
                        el(ToggleControl, {
                            label: __('Assistente de IA (resumo e perguntas)', 'pdf-smart-viewer'),
                            checked: a.ai === 'yes',
                            onChange: function (value) { set({ ai: value ? 'yes' : 'no' }); }
                        }),
                        el(ToggleControl, {
                            label: __('Exibir QR Code', 'pdf-smart-viewer'),
                            checked: a.qrcode === 'yes',
                            onChange: function (value) { set({ qrcode: value ? 'yes' : 'no' }); }
                        })
                    ),
                    el(PanelBody, { title: __('Dimensões', 'pdf-smart-viewer'), initialOpen: false },
                        el(RangeControl, {
                            label: __('Altura do visualizador (px)', 'pdf-smart-viewer'),
                            value: a.height,
                            min: 300,
                            max: 2000,
                            step: 50,
                            onChange: function (value) { set({ height: value || 700 }); }
                        }),
                        el(SelectControl, {
                            label: __('Largura', 'pdf-smart-viewer'),
                            value: a.width,
                            options: [
                                { label: __('Largura total', 'pdf-smart-viewer'), value: '100%' },
                                { label: '640 px', value: '640px' },
                                { label: '800 px', value: '800px' },
                                { label: '960 px', value: '960px' },
                                { label: '1200 px', value: '1200px' }
                            ],
                            onChange: function (value) { set({ width: value }); }
                        })
                    )
                ),
                el('div', { className: 'psv-block-editor' },
                    el('strong', {}, __('PDF Smart Viewer', 'pdf-smart-viewer')),
                    el('p', {}, a.url || a.id ? __('Documento configurado. As opções serão aplicadas na visualização da página.', 'pdf-smart-viewer') : __('Selecione um PDF ou informe uma URL nas configurações do bloco.', 'pdf-smart-viewer')),
                    el('p', {}, __('Exibição:', 'pdf-smart-viewer') + ' ' + (a.button === 'yes' ? __('Botão', 'pdf-smart-viewer') : __('Link', 'pdf-smart-viewer')) + ' · ' + a.width + ' · ' + a.height + 'px')
                )
            );
        },

        save: function () {
            return null;
        }
    });
})(
    window.wp.blocks,
    window.wp.element,
    window.wp.components,
    window.wp.blockEditor
);
