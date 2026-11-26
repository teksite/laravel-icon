/**
 * @typedef {'outline' | 'solid'} IconType
 * @typedef {Record<string, string>} IconMap
 */

import outlineList from "./outline.json" with {type: "json"};
import solidList from "./solid.json" with {type: "json"};


const SVG_NS = "http://www.w3.org/2000/svg";
const ICON_SELECTOR = "i.tkicon";
const MAX_MARKUP_LENGTH = 32768;

const DEFAULTS = Object.freeze({
    SIZE: "24",
    VIEW_BOX: "0 0 24 24",
    STROKE_WIDTH: "1",
    STROKE_LINECAP: "round",
    STROKE_LINEJOIN: "round"
});

/**
 * Allowlist used when icon markup is turned into DOM nodes. It mirrors the
 * server-side sanitizer: anything not listed here is dropped, not repaired.
 */
const ALLOWED_TAGS = new Set([
    "path", "circle", "ellipse", "rect", "line", "polyline", "polygon", "g", "defs",
    "clipPath", "mask", "linearGradient", "radialGradient", "stop"
]);

const ALLOWED_ATTRIBUTES = new Set([
    "d", "cx", "cy", "r", "rx", "ry", "x", "y", "x1", "y1", "x2", "y2", "width", "height", "points",
    "transform", "id", "class", "fill", "fill-rule", "fill-opacity", "clip-rule", "clip-path", "mask",
    "stroke", "stroke-width", "stroke-linecap", "stroke-linejoin", "stroke-miterlimit",
    "stroke-dasharray", "stroke-dashoffset", "stroke-opacity", "vector-effect", "opacity", "offset", "stop-color",
    "stop-opacity", "gradientUnits", "gradientTransform", "fx", "fy", "clipPathUnits", "maskUnits"
]);

const SAFE_VALUE = /^[A-Za-z0-9\s.,\-+#()%_]*$/;

const ALLOWED_FUNCTIONS = new Set([
    "matrix", "translate", "scale", "rotate", "skewX", "skewY", "rgb", "rgba", "hsl", "hsla", "url"
]);


/**
 * Cache of resolved icon markup.
 *
 * @type {Map<string, string>}
 */
const iconCache = new Map();


/**
 * @param {IconMap | null} [customList]
 * @returns {void}
 */
export default function iconSetter(customList = null) {
    const icons = document.querySelectorAll(ICON_SELECTOR);

    if (icons.length === 0) return;

    for (const icon of icons) {
        replaceIcon(icon, customList);
    }
}


/**
 * @param {HTMLElement} icon
 * @param {IconMap | null} customList
 * @returns {void}
 */
function replaceIcon(icon, customList) {
    const name = icon.dataset.icon;

    if (!name) {
        console.warn("Missing data-icon/icon attribute");
        return;
    }

    const type = icon.dataset.type ?? "outline";

    const markup = getIcon(name, type, customList);

    if (!markup) {
        console.warn(`Icon "${name}" not found`);
        return;
    }

    try {
        const svg = createSvgElement(icon, name, markup);

        if (svg === null) {
            console.warn(`Icon "${name}" was rejected because it contains unsupported markup`);
            return;
        }

        icon.replaceWith(svg);
    } catch (error) {
        console.error(`Failed to replace icon "${name}":`, error);
    }
}


/**
 * Own properties only: names such as "constructor" or "__proto__" must never resolve.
 *
 * @param {{}} list
 * @param {string} name
 * @returns {string | undefined}
 */
function lookup(list, name) {
    if (!list || !Object.hasOwn(list, name)) return undefined;

    const value = list[name];

    return typeof value === "string" && value.length <= MAX_MARKUP_LENGTH ? value : undefined;
}


/**
 * @param {string} name
 * @param {string} type
 * @param {IconMap | null} customList
 * @returns {string | undefined}
 */
function getIcon(name, type, customList) {
    const custom = lookup(customList, name);

    if (custom) return custom;

    const cacheKey = `${type}:${name}`;

    const cached = iconCache.get(cacheKey);

    if (cached !== undefined) return cached;

    const markup = lookup(type === "solid" ? solidList : outlineList, name);

    if (markup) iconCache.set(cacheKey, markup);

    return markup;
}


/**
 * @param {string} value
 * @returns {boolean}
 */
function isSafeValue(value) {
    if (!SAFE_VALUE.test(value)) return false;

    for (const match of value.matchAll(/([A-Za-z]*)\(([^)]*)\)?/g)) {
        if (!ALLOWED_FUNCTIONS.has(match[1])) return false;

        if (match[1] === "url" && !/^#[A-Za-z0-9_-]+$/.test(match[2].trim())) return false;
    }

    return true;
}

/**
 * Copy a parsed node into the target document, keeping only allowlisted tags and attributes.
 * Returns null as soon as anything unsupported is found.
 *
 * @param {Element} source
 * @returns {Element | null}
 */
function cloneSafe(source) {
    if (!ALLOWED_TAGS.has(source.localName) || source.namespaceURI !== SVG_NS) return null;

    const copy = document.createElementNS(SVG_NS, source.localName);

    for (const attr of source.attributes) {
        if (!ALLOWED_ATTRIBUTES.has(attr.name) || !isSafeValue(attr.value)) return null;

        copy.setAttribute(attr.name, attr.value);
    }

    for (const child of source.childNodes) {
        if (child.nodeType === Node.TEXT_NODE && child.nodeValue.trim() === "") continue;

        if (child.nodeType !== Node.ELEMENT_NODE) return null;

        const safeChild = cloneSafe(child);

        if (safeChild === null) return null;

        copy.appendChild(safeChild);
    }

    return copy;
}

/**
 * @param {HTMLElement} original
 * @param {string} iconName
 * @param {string} markup
 * @returns {SVGElement | null}
 */
function createSvgElement(original, iconName, markup) {
    const parsed = new DOMParser().parseFromString(`<svg xmlns="${SVG_NS}">${markup}</svg>`, "image/svg+xml");
    const root = parsed.documentElement;

    if (root.localName !== "svg" || parsed.getElementsByTagName("parsererror").length > 0) return null;

    const children = [];

    for (const child of root.childNodes) {
        if (child.nodeType === Node.TEXT_NODE && child.nodeValue.trim() === "") continue;

        if (child.nodeType !== Node.ELEMENT_NODE) return null;

        const safeChild = cloneSafe(child);

        if (safeChild === null) return null;

        children.push(safeChild);
    }

    const svg = document.createElementNS(SVG_NS, "svg");

    copyAttributes(original, svg, iconName);

    svg.append(...children);

    return svg;
}

/**
 * @param {HTMLElement} original
 * @param {SVGElement} svg
 * @param {string} iconName
 * @returns {void}
 */
function copyAttributes(original, svg, iconName) {
    for (const attr of original.attributes) {
        const name = attr.name;

        if (name === "data-icon" || name === "data-type") continue;

        // Event handlers and inline styles are never copied onto the generated element.
        if (name.startsWith("on") || name === "style") continue;

        try {
            svg.setAttribute(name, attr.value);
        } catch {
            // Attribute names that are valid in HTML but not in SVG are skipped.
        }
    }

    const size = original.getAttribute("size") ?? DEFAULTS.SIZE;

    if (!svg.hasAttribute("width")) {
        svg.setAttribute("width", size);
    }

    if (!svg.hasAttribute("height")) {
        svg.setAttribute("height", size);
    }

    if (!svg.hasAttribute("viewBox")) {
        svg.setAttribute("viewBox", DEFAULTS.VIEW_BOX);
    }

    if (!svg.hasAttribute("stroke-width")) {
        svg.setAttribute("stroke-width", DEFAULTS.STROKE_WIDTH);
    }

    if (!svg.hasAttribute("stroke-linecap")) {
        svg.setAttribute("stroke-linecap", DEFAULTS.STROKE_LINECAP);
    }

    if (!svg.hasAttribute("stroke-linejoin")) {
        svg.setAttribute("stroke-linejoin", DEFAULTS.STROKE_LINEJOIN);
    }

    svg.classList.add(iconName);
}
