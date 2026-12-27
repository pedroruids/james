/** Para pedidos `fetch` que mudam alguma coisa: o Laravel lê este valor em `X-XSRF-TOKEN`. */
export function xsrfToken(): string {
    const cookie = document.cookie
        .split('; ')
        .find((value) => value.startsWith('XSRF-TOKEN='));

    return cookie ? decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) : '';
}
