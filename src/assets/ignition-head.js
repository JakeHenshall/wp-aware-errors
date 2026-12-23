// Ignition nests three <main> elements, but a page can have only one main area. This
// runs before Ignition's script, so that it creates plain boxes in their place;
// ignition-page.js then marks the outer one as the main area.
document.createElement = ((create) => (name, options) => {
    if (name !== 'main') return create.call(document, name, options);
    const box = create.call(document, 'div', options);
    box.dataset.main = '';
    return box;
})(document.createElement);
