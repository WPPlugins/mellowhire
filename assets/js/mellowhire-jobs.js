/* global wp, mellowhireJobs */
(function () {
    'use strict';

    var name = 'mellowhire/jobs';
    wp.domReady(function () {
        wp.blocks.registerBlockVariation('core/query', {
            name: name,
            title: mellowhireJobs.title,
            description: mellowhireJobs.description,
            icon: wp.element.createElement('img', {
                src: mellowhireJobs.icon,
                alt: '',
                width: 24,
                height: 24
            }),
            scope: ['inserter'],
            isActive: function (attributes) {
                return attributes.namespace === name;
            },
            attributes: {
                namespace: name,
                query: {
                    postType: mellowhireJobs.postType,
                    inherit: false,
                    perPage: 10,
                    offset: 0,
                    pages: 0,
                    order: 'desc',
                    orderBy: 'date',
                    sticky: '',
                    author: '',
                    search: '',
                    exclude: []
                }
            },
            allowedControls: ['order', 'taxQuery', 'search'],
            innerBlocks: [
                ['core/post-template', {}, [
                    ['core/post-title', { isLink: true, level: 3 }],
                    ['core/post-excerpt']
                ]],
                ['core/query-pagination', {}, [
                    ['core/query-pagination-previous'],
                    ['core/query-pagination-numbers'],
                    ['core/query-pagination-next']
                ]],
                ['core/query-no-results', {}, [
                    ['core/paragraph', { content: mellowhireJobs.empty }]
                ]]
            ]
        });
    });
}());
