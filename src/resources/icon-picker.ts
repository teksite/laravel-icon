import outlineJson from "./outline.json" with {type: "json"};
import solidJson from "./solid.json" with {type: "json"};

export type IconType = "outline" | "solid";
export type IconMap = Record<string, string>;

const SVG_NS = "http://www.w3.org/2000/svg";
const ICON_SELECTOR = "i.tkicon";
const MAX_MARKUP_LENGTH = 32768;
// Icons are a few levels deep at most; the limit stops hostile nesting.
const MAX_DEPTH = 16;
const DEFAULT_SIZE = "24";

/** Attributes added to the generated <svg> unless the author already set them. */
const DEFAULT_ATTRIBUTES: ReadonlyArray<readonly [string, string]> = [
    ["viewBox", "0 0 24 24"],
    ["stroke-width", "1"],
    ["stroke-linecap", "round"],
    ["stroke-linejoin", "round"]
];

const ICON_SETS: Readonly<Record<IconType, IconMap>> = {
    outline: outlineJson,
    solid: solidJson
};

const words = (list: string): ReadonlySet<string> => new Set(list.split(" "));

/**
 * Allowlists used when icon markup is turned into DOM nodes. They mirror the
 * server-side sanitizer: anything not listed here is rejected, not repaired.
 */
const ALLOWED_TAGS = words(
    "path circle ellipse rect line polyline polygon g defs clipPath mask linearGradient radialGradient stop"
);

const ALLOWED_ATTRIBUTES = words(
    "d cx cy r rx ry x y x1 y1 x2 y2 width height points style transform id class " +
    "fill fill-rule fill-opacity clip-rule clip-path mask stroke stroke-width stroke-linecap " +
    "stroke-linejoin stroke-miterlimit stroke-dasharray stroke-dashoffset stroke-opacity " +
    "vector-effect opacity offset stop-color stop-opacity gradientUnits gradientTransform " +
    "fx fy clipPathUnits maskUnits"
);

const SAFE_VALUE = /^[A-Za-z0-9\s.,\-+#()%_]*$/;
const FUNCTION_CALL = /([A-Za-z]*)\(([^)]*)\)?/g;
const ALLOWED_FUNCTION = /^(?:matrix|translate|scale|rotate|skew[XY]|rgba?|hsla?)$/;
const LOCAL_REFERENCE = /^#[A-Za-z0-9_-]+$/;

/**
 * Sanitized markup, parsed once per distinct markup string and cloned for every icon.
 * `null` marks markup that was rejected, so it is never parsed twice.
 */
const templateCache = new Map<string, DocumentFragment | null>();

let parser: DOMParser | undefined;

export default function iconSetter(customList: IconMap | null = null): void {
    const icons = document.querySelectorAll<HTMLElement>(ICON_SELECTOR);

    for (const icon of icons) {
        replaceIcon(icon, customList);
    }
}

function replaceIcon(icon: HTMLElement, customList: IconMap | null): void {
    const name = icon.dataset.icon;

    if (!name) {
        console.warn("Missing data-icon/icon attribute");
        return;
    }

    const type: IconType = icon.dataset.type === "solid" ? "solid" : "outline";
    const markup = lookup(customList, name) || lookup(ICON_SETS[type], name);

    if (!markup) {
        console.warn(`Icon "${name}" not found`);
        return;
    }

    const template = getTemplate(markup);

    if (template === null) {
        console.warn(`Icon "${name}" was rejected because it contains unsupported markup`);
        return;
    }

    try {
        icon.replaceWith(createSvg(icon, name, template));
    } catch (error) {
        console.error(`Failed to replace icon "${name}":`, error);
    }
}

/**
 * Own properties only: names such as "constructor" or "__proto__" must never resolve.
 */
function lookup(list: IconMap | null | undefined, name: string): string | undefined {
    if (!list || !Object.hasOwn(list, name)) return undefined;

    const value: unknown = list[name];

    return typeof value === "string" && value.length <= MAX_MARKUP_LENGTH ? value : undefined;
}

function getTemplate(markup: string): DocumentFragment | null {
    const cached = templateCache.get(markup);

    if (cached !== undefined) return cached;

    const template = buildTemplate(markup);

    templateCache.set(markup, template);

    return template;
}

function buildTemplate(markup: string): DocumentFragment | null {
    parser ??= new DOMParser();

    const parsed = parser.parseFromString(`<svg xmlns="${SVG_NS}">${markup}</svg>`, "image/svg+xml");
    const root = parsed.documentElement;

    if (root.localName !== "svg" || parsed.getElementsByTagName("parsererror").length > 0) return null;

    const fragment = document.createDocumentFragment();

    return copyChildren(root, fragment, 0) ? fragment : null;
}

function isSafeValue(value: string): boolean {
    if (!SAFE_VALUE.test(value)) return false;

    for (const [, fn = "", arg = ""] of value.matchAll(FUNCTION_CALL)) {
        if (fn === "url" ? !LOCAL_REFERENCE.test(arg.trim()) : !ALLOWED_FUNCTION.test(fn)) return false;
    }

    return true;
}

function isBlankText(node: Node): boolean {
    return node.nodeType === Node.TEXT_NODE && (node.nodeValue ?? "").trim() === "";
}

/**
 * Copy the children of a parsed node into the target, keeping only allowlisted tags and attributes.
 * Returns false as soon as anything unsupported is found.
 */
function copyChildren(from: Node, to: Node, depth: number): boolean {
    if (depth > MAX_DEPTH) return false;

    for (const child of from.childNodes) {
        if (isBlankText(child)) continue;

        if (child.nodeType !== Node.ELEMENT_NODE) return false;

        const copy = cloneSafe(child as Element, depth);

        if (copy === null) return false;

        to.appendChild(copy);
    }

    return true;
}

function cloneSafe(source: Element, depth: number): Element | null {
    if (!ALLOWED_TAGS.has(source.localName) || source.namespaceURI !== SVG_NS) return null;

    const copy = document.createElementNS(SVG_NS, source.localName);

    for (const {name, value} of source.attributes) {
        if (!ALLOWED_ATTRIBUTES.has(name) || !isSafeValue(value)) return null;

        copy.setAttribute(name, value);
    }

    return copyChildren(source, copy, depth + 1) ? copy : null;
}

function createSvg(original: HTMLElement, iconName: string, template: DocumentFragment): SVGSVGElement {
    const svg = document.createElementNS(SVG_NS, "svg");

    copyAttributes(original, svg, iconName);

    svg.append(template.cloneNode(true));

    return svg;
}

function setDefault(element: Element, name: string, value: string): void {
    if (!element.hasAttribute(name)) element.setAttribute(name, value);
}

function copyAttributes(original: HTMLElement, svg: SVGSVGElement, iconName: string): void {
    for (const {name, value} of original.attributes) {
        // Event handlers must never reach the generated element.
        if (name === "data-icon" || name === "data-type" || name.startsWith("on")) continue;

        try {
            svg.setAttribute(name, value);
        } catch {
            // Attribute names that are valid in HTML but not in SVG are skipped.
        }
    }

    const size = original.getAttribute("size") ?? DEFAULT_SIZE;

    setDefault(svg, "width", size);
    setDefault(svg, "height", size);

    for (const [name, value] of DEFAULT_ATTRIBUTES) {
        setDefault(svg, name, value);
    }

    svg.classList.add(iconName);
}
