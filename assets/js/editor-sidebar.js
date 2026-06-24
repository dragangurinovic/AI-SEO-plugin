(function (wp) {
    'use strict';

    const { registerPlugin } = wp.plugins;
    const { PluginSidebar, PluginSidebarMoreMenuItem } = wp.editPost;
    const { PanelBody, Button, Spinner, Notice } = wp.components;
    const { useState } = wp.element;
    const { useSelect } = wp.data;
    const { createElement: el } = wp.element;

    const AISEOSidebar = () => {
        const [loading, setLoading] = useState(false);
        const [results, setResults] = useState(null);
        const [error, setError] = useState(null);

        const postId = useSelect(select =>
            select('core/editor').getCurrentPostId()
        );

        const handleGenerate = async (force = false) => {
            setLoading(true);
            setError(null);
            setResults(null);

            try {
                const response = await wp.apiFetch({
                    url: aispEditor.restUrl + 'process/single-post',
                    method: 'POST',
                    data: { id: postId, force },
                });
                setResults(response.results);
            } catch (err) {
                setError(err.message || 'Failed to generate SEO data');
            }

            setLoading(false);
        };

        return el(
            PluginSidebar,
            {
                name: 'ai-seo-optimizer',
                title: 'AI SEO Optimizer',
                icon: 'superhero-alt',
            },
            el(
                PanelBody,
                { title: 'Generate SEO Meta', initialOpen: true },
                el('p', null, 'Generate missing SEO fields using AI. Only empty fields are filled.'),
                el(
                    Button,
                    {
                        variant: 'primary',
                        onClick: () => handleGenerate(false),
                        disabled: loading,
                        style: { marginRight: '8px' },
                    },
                    loading ? el(Spinner, null) : 'Generate Missing'
                ),
                el(
                    Button,
                    {
                        variant: 'secondary',
                        onClick: () => {
                            if (confirm('This will overwrite ALL existing SEO fields. Continue?')) {
                                handleGenerate(true);
                            }
                        },
                        disabled: loading,
                    },
                    'Regenerate All'
                ),
                error && el(
                    Notice,
                    { status: 'error', isDismissible: false, style: { marginTop: '12px' } },
                    error
                ),
                results && el(
                    'div',
                    { style: { marginTop: '16px' } },
                    el('h4', { style: { marginBottom: '8px' } }, 'Results:'),
                    ...Object.entries(results).map(([key, value]) =>
                        el(
                            'div',
                            {
                                key,
                                style: {
                                    padding: '6px 8px',
                                    marginBottom: '4px',
                                    borderRadius: '3px',
                                    fontSize: '12px',
                                    background: value.startsWith?.('skipped') ? '#f0f0f1'
                                        : value.startsWith?.('error') ? '#fcf0f1'
                                        : '#edfaef',
                                },
                            },
                            el('strong', null, key.replace(/_/g, ' ') + ': '),
                            el('span', null,
                                value.startsWith?.('skipped') ? 'Skipped (exists)'
                                    : value.startsWith?.('error') ? 'Error'
                                    : value.length > 80 ? value.substring(0, 80) + '...'
                                    : value
                            )
                        )
                    )
                )
            )
        );
    };

    registerPlugin('ai-seo-optimizer', {
        render: AISEOSidebar,
        icon: 'superhero-alt',
    });
})(window.wp);
