// Adds what Ignition's page lacks for WordPress and for keyboard and screen-reader
// users. It only adds to the page: without it, everything still works as before.
(() => {
    const app = document.getElementById('app');
    const context = document.getElementById('wp-aware-context');
    if (!app) return;

    const all = (selector) => app.querySelectorAll(selector);
    const set = (element, name, value) => {
        if (element && element.getAttribute(name) !== String(value)) element.setAttribute(name, value);
    };
    const scrollable = (element, role, label) => {
        set(element, 'role', role);
        set(element, 'aria-label', label);
        set(element, 'tabindex', 0);
    };

    // Menu entries are a button inside a link: two tab stops for one control.
    const menuItem = (item) => {
        const button = item.querySelector(':scope > a > button');
        if (!button) return;
        const link = button.parentElement;
        const menu = link.nextElementSibling;
        if (!menu) {
            set(button, 'tabindex', -1);
            return;
        }
        const open = !menu.classList.contains('opacity-0');
        if (link.getAttribute('href') === '#settings') set(button, 'aria-label', 'Settings');
        link.removeAttribute('href');
        set(button, 'aria-expanded', open);
        // A closed menu is only transparent; keep the keyboard out of it.
        menu.inert = !open;
    };

    // Frames react to clicks only.
    const frame = (item) => {
        const row = item.firstElementChild;
        if (!row) return;
        if (!row.hasAttribute('role') && !item.querySelector('button, a')) {
            row.addEventListener('keydown', (event) => {
                if (event.key !== 'Enter' && event.key !== ' ') return;
                event.preventDefault();
                row.click();
            });
            set(row, 'role', 'button');
            set(row, 'tabindex', 0);
            set(row, 'aria-label', item.innerText.replace(/\s+/g, ' ').replace(/ ?([/.:]) ?/g, '$1').trim());
        }
        if (row.getAttribute('role') === 'button') set(row, 'aria-current', item.classList.contains('bg-red-500'));
    };

    // The request header or variable that a value belongs to.
    const labelOf = (element) => element.closest('dd')?.previousElementSibling?.textContent.trim() ?? '';

    const improve = () => {
        const page = app.querySelector(':scope > [data-main]');
        if (!page || !page.firstElementChild) return;
        set(page, 'role', 'main');

        if (context && context.parentElement !== page) page.firstElementChild.after(context);

        all('nav > div ul > li').forEach(menuItem);
        const choices = app.querySelector('nav .flex-col:has(> label #editor-select)');
        if (choices && !document.getElementById('wp-aware-settings-note')) {
            const note = document.createElement('p');
            note.id = 'wp-aware-settings-note';
            const theme = choices.querySelector('button:has(#theme-name)');
            if (theme) {
                theme.previousElementSibling.id = 'wp-aware-theme-label';
                set(theme, 'aria-labelledby', 'wp-aware-theme-label theme-name');
            }
            note.className = 'text-xs';
            note.textContent = 'These apply to this page only. To change the theme for good, go to Tools, then Error appearance, in WordPress.';
            choices.append(note);
        }
        all('#frames li').forEach(frame);
        // The title bar slides out from behind the menu after scrolling.
        const titleBar = app.querySelector(':scope > nav .absolute:has(a.min-w-0)');
        if (titleBar) titleBar.inert = !titleBar.classList.contains('translate-y-10');
        scrollable(app.querySelector('#frames'), 'region', 'Stack frames');
        set(app.querySelector(':scope > nav'), 'aria-label', 'Error page');
        set(app.querySelector('section nav:has(ul)'), 'aria-label', 'Request and context');

        // Ignition has no heading for the error itself.
        const message = app.querySelector('#exception .text-xl');
        set(message, 'role', 'heading');
        set(message, 'aria-level', 1);
        all('section h1').forEach((heading) => set(heading, 'aria-level', 3));

        const source = page.querySelector('[data-main]:not(#exception)');
        if (source && !document.getElementById('wp-aware-source-note')) {
            const note = document.createElement('p');
            note.id = 'wp-aware-source-note';
            note.textContent = 'Source code is kept off this page for security. Open the file above in your editor to see the line.';
            source.before(note);
            // The empty line-number column would be announced as a nameless navigation area.
            set(source.querySelector('nav'), 'role', 'none');
        }

        all('pre').forEach((block) => {
            if (block.scrollWidth > block.clientWidth || block.scrollHeight > block.clientHeight) scrollable(block, 'group', labelOf(block) || 'Scrollable value');
        });
        all('button:not([title], [aria-label])').forEach((button) => {
            if (button.textContent.trim() !== '') return;
            const solution = page.firstElementChild.contains(button);
            set(button, 'aria-label', solution ? 'Show or hide the suggested solution' : `Show or hide the full ${labelOf(button)} value`.replace('  ', ' '));
        });
        all('dd button[title="Copy to clipboard"]').forEach((button) => set(button, 'aria-label', `Copy ${labelOf(button)}`));
    };

    new MutationObserver(improve).observe(app, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] });
    improve();
})();
