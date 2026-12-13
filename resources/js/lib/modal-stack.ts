type Handler = (event: KeyboardEvent) => void;

const stack: Handler[] = [];
let previousOverflow = '';

function dispatch(event: KeyboardEvent): void {
    if (!event.defaultPrevented) stack.at(-1)?.(event);
}

export function registerModal(handler: Handler): () => boolean {
    if (!stack.length) {
        previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        document.addEventListener('keydown', dispatch);
    }
    stack.push(handler);
    return () => {
        const index = stack.indexOf(handler);
        if (index < 0) return false;
        stack.splice(index, 1);
        if (!stack.length) {
            document.removeEventListener('keydown', dispatch);
            document.body.style.overflow = previousOverflow;
        }
        return index === stack.length;
    };
}
