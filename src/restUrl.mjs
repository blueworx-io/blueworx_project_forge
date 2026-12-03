/**
 * Where a REST path is asked for (#629).
 *
 * With pretty permalinks WordPress gives the REST address as a path, and a
 * route's own query string follows it as usual. With plain permalinks it
 * gives `/?rest_route=/blueworx-forge/v1`, so the route sits inside a query
 * already: a second `?` would become part of the route, and WordPress would
 * answer 404. Its query then joins on with `&`.
 *
 * Plain JavaScript with no DOM, so it can be tested with node alone.
 *
 * @param {string} base The REST address WordPress gave the app.
 * @param {string} path The route and its query, such as `/servers?check=now`.
 * @returns {string}
 */
export function restUrlFor(base, path) {
  const root = base.replace(/\/$/, '');

  return root.includes('?') ? `${root}${path.replace('?', '&')}` : `${root}${path}`;
}
