(() => {
    const form = document.getElementById('rotban_form');
    const boxes = [...form.querySelectorAll('input[type="checkbox"]')];
    const count = document.getElementById('selection-count');
    const bar = document.getElementById('selection-bar');
    const barCount = document.getElementById('bar-count');
    const message = document.getElementById('form-message');
    const result = document.getElementById('result');
    const url = document.getElementById('rotban_url');
    const copy = document.getElementById('copy-button');
    function updateSelection() {
        const selected = boxes.filter(box => box.checked).length;
        count.textContent = selected;
        barCount.textContent = `${selected} ${selected === 1 ? 'Banner ausgewählt' : 'Banner ausgewählt'}`;
        bar.hidden = selected === 0;
        result.hidden = true;
        message.textContent = '';
    }
    boxes.forEach(box => box.addEventListener('change', updateSelection));
    document.getElementById('cid').addEventListener('input', () => { result.hidden = true; });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        message.textContent = '';
        result.hidden = true;
        if (!boxes.some(box => box.checked)) { message.textContent = 'Bitte wähle mindestens ein Banner aus.'; return; }
        const button = form.querySelector('button[type="submit"]');
        button.disabled = true;
        try {
            const response = await fetch('create_url.php', {method: 'POST', body: new URLSearchParams(new FormData(form))});
            const text = await response.text();
            if (!response.ok) throw new Error(text);
            url.value = text;
            result.hidden = false;
            copy.textContent = 'Link kopieren';
        } catch (error) { message.textContent = error.message || 'Der Link konnte nicht erstellt werden.'; }
        finally { button.disabled = false; }
    });
    copy.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(url.value);
            copy.textContent = 'Kopiert!';
        } catch {
            url.select();
            message.textContent = 'Bitte kopiere den markierten Link manuell.';
        }
    });
})();
