(function (blocks, element, components, blockEditor) {
    'use strict';

    const createElement = element.createElement;
    const InspectorControls = blockEditor.InspectorControls;
    const PanelBody = components.PanelBody;
    const TextControl = components.TextControl;
    const __ = window.wp.i18n.__;

    blocks.registerBlockType('pdf-smart-viewer/viewer', {
        title: __('PDF Smart Viewer', 'pdf-smart-viewer'),
        icon: 'media-document',
        category: 'widgets',

        attributes: {
            url: {
                type: 'string',
                default: ''
            },
            title: {
                type: 'string',
                default: __('Visualizar PDF', 'pdf-smart-viewer')
            }
        },

        edit: function (props) {
            const url = props.attributes.url;
            const title = props.attributes.title;

            return createElement(
                'div',
                { className: 'psv-block-editor' },
                createElement(
                    InspectorControls,
                    {},
                    createElement(
                        PanelBody,
                        { title: __('Configurações', 'pdf-smart-viewer'), initialOpen: true },
                        createElement(TextControl, {
                            label: __('URL do PDF', 'pdf-smart-viewer'),
                            type: 'url',
                            value: url,
                            onChange: function (value) {
                                props.setAttributes({ url: value });
                            }
                        }),
                        createElement(TextControl, {
                            label: __('Texto do botão', 'pdf-smart-viewer'),
                            value: title,
                            onChange: function (value) {
                                props.setAttributes({ title: value });
                            }
                        })
                    )
                ),
                createElement(
                    'p',
                    {},
                    'PDF Smart Viewer: ',
                    url || __('Configure a URL do PDF.', 'pdf-smart-viewer')
                ),
                title ? createElement('p', {}, __('Botão:', 'pdf-smart-viewer') + ' ' + title) : null
            );
        },

        save: function () {
            // The PHP render_callback generates the frontend markup.
            return null;
        }
    });
})(
    window.wp.blocks,
    window.wp.element,
    window.wp.components,
    window.wp.blockEditor
);
