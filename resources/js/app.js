// The clipboard needs HTTPS, so older phones and local addresses use the second way.
window.copyText = async (input) => {
    try {
        await navigator.clipboard.writeText(input.value);
    } catch {
        input.select();
        document.execCommand('copy');
    }
};
