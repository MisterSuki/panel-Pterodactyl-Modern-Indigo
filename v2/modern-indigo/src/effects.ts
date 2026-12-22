/*
 * The animated backgrounds of Modern Indigo: the same WebGL shaders as on 1.x (public/js/appearance.js), painted with
 * the accent colour and two neighbours of it on the colour wheel.
 */

export const EFFECTS = ['aurora', 'silk', 'plasma', 'waves', 'lines', 'glow', 'beams', 'stars', 'bubbles'] as const;

export type Effect = (typeof EFFECTS)[number];

type Rgb = [number, number, number];

const COMMON = [
    'precision mediump float;',
    'uniform vec2 r; uniform float t; uniform vec3 c1; uniform vec3 c2; uniform vec3 c3;',
    'float hash(vec2 p){ p = fract(p * vec2(123.34, 456.21)); p += dot(p, p + 45.32); return fract(p.x * p.y); }',
    'float noise(vec2 p){ vec2 i = floor(p); vec2 f = fract(p); f = f * f * (3.0 - 2.0 * f);',
    '  return mix(mix(hash(i), hash(i + vec2(1.0, 0.0)), f.x), mix(hash(i + vec2(0.0, 1.0)), hash(i + vec2(1.0, 1.0)), f.x), f.y); }',
    'float fbm(vec2 p){ float v = 0.0; float a = 0.5; for (int i = 0; i < 4; i++) { v += a * noise(p); p *= 2.02; a *= 0.5; } return v; }',
    'vec3 bg(vec2 uv){ return mix(vec3(0.016, 0.02, 0.05), vec3(0.035, 0.028, 0.08), uv.y); }',
].join('\n');

const SHADERS: Record<Effect, string[]> = {
    aurora: [
        'void main(){ vec2 uv = gl_FragCoord.xy / r; float asp = r.x / r.y;',
        '  float x = uv.x * asp;',
        '  float curtain = fbm(vec2(x * 1.4 + t * 0.04, t * 0.06));',
        '  float streak = fbm(vec2(x * 9.0 + curtain * 4.0, t * 0.12));',
        '  float top = 0.58 + curtain * 0.32;',
        '  float body = smoothstep(top - 0.5, top, uv.y) * (1.0 - smoothstep(top, top + 0.22, uv.y));',
        '  float glow = body * (0.3 + 0.7 * streak);',
        '  vec3 col = mix(c1, c2, smoothstep(0.25, 0.75, curtain));',
        '  col = mix(col, c3, smoothstep(top - 0.15, top + 0.15, uv.y) * 0.7);',
        '  gl_FragColor = vec4(bg(uv) + col * glow * 0.85, 1.0); }',
    ],
    silk: [
        'void main(){ vec2 uv = gl_FragCoord.xy / r; vec2 p = uv * vec2(r.x / r.y, 1.0) * 2.6; float k = t * 0.22;',
        '  p += vec2(sin(p.y * 0.9 + k) * 0.5, cos(p.x * 0.7 - k) * 0.35);',
        '  float w = sin(p.x * 1.5 + p.y * 2.2 + sin(p.y * 1.4 - k * 1.6) * 1.6 + k * 2.0);',
        '  float fold = 0.5 + 0.5 * w; float shine = pow(fold, 6.0);',
        '  float grain = (hash(gl_FragCoord.xy + fract(t)) - 0.5) * 0.035;',
        '  vec3 col = mix(bg(uv), c1 * 0.42, fold * 0.85) + mix(c3, vec3(1.0), 0.3) * shine * 0.2 + grain;',
        '  gl_FragColor = vec4(col, 1.0); }',
    ],
    plasma: [
        'void main(){ vec2 uv = gl_FragCoord.xy / r; vec2 p = (gl_FragCoord.xy - 0.5 * r) / r.y; float k = t * 0.18;',
        '  float v = sin(p.x * 3.0 + k * 2.0) + sin(p.y * 2.6 - k * 1.5) + sin((p.x + p.y) * 2.2 + k) + sin(length(p * 3.2) - k * 1.3);',
        '  v *= 0.25;',
        '  vec3 col = mix(c1, c2, 0.5 + 0.5 * sin(v * 3.14 + k));',
        '  col = mix(col, c3, 0.5 + 0.5 * cos(v * 2.0 - k));',
        '  float m = smoothstep(-0.35, 0.95, v);',
        '  gl_FragColor = vec4(bg(uv) + col * m * 0.75, 1.0); }',
    ],
    waves: [
        'void main(){ vec2 uv = gl_FragCoord.xy / r; vec3 col = bg(uv);',
        '  for (int i = 0; i < 5; i++) { float f = float(i);',
        '    float y = 0.18 + f * 0.13 + 0.06 * sin(uv.x * (2.0 + f * 0.5) + t * (0.22 + f * 0.05) + f * 1.7);',
        '    float band = smoothstep(y + 0.16, y - 0.02, uv.y);',
        '    vec3 c = mix(c1, c2, f / 4.0);',
        '    col = mix(col, c * (0.55 - f * 0.05), band * 0.42);',
        '    col += c * exp(-abs(uv.y - y) * 90.0) * 0.22; }',
        '  gl_FragColor = vec4(col, 1.0); }',
    ],
    lines: [
        'void main(){ vec2 uv = gl_FragCoord.xy / r; vec3 col = bg(uv); float px = 1.0 / r.y;',
        '  for (int i = 0; i < 16; i++) { float f = float(i) / 15.0;',
        '    float y = 0.5 + (f - 0.5) * 0.55 + 0.14 * sin(uv.x * 2.8 + t * 0.32 + f * 2.4) * sin(uv.x * 1.2 - t * 0.17 + f);',
        '    float d = abs(uv.y - y);',
        '    vec3 c = mix(c1, c2, f);',
        '    col += c * (smoothstep(px * 2.2, 0.0, d) * 0.55 + exp(-d * 70.0) * 0.05); }',
        '  gl_FragColor = vec4(col, 1.0); }',
    ],
    glow: [
        'void main(){ vec2 uv = gl_FragCoord.xy / r;',
        '  float y = 0.5 + 0.05 * sin(uv.x * 6.0 + t * 0.7) + 0.03 * sin(uv.x * 13.0 - t * 1.0);',
        '  float d = abs(uv.y - y);',
        '  vec3 c = mix(mix(c3, c1, smoothstep(0.0, 0.5, uv.x)), c2, smoothstep(0.5, 1.0, uv.x));',
        '  vec3 col = bg(uv) + c * (exp(-d * 110.0) * 1.1 + exp(-d * 14.0) * 0.22 + exp(-d * 3.0) * 0.06);',
        '  gl_FragColor = vec4(col, 1.0); }',
    ],
    beams: [
        'void main(){ vec2 uv = gl_FragCoord.xy / r; vec3 col = bg(uv);',
        '  for (int i = 0; i < 8; i++) { float f = float(i);',
        '    float x = fract(0.07 + f * 0.131 + 0.025 * sin(t * 0.25 + f * 1.3));',
        '    float w = 0.012 + 0.03 * hash(vec2(f, 2.0));',
        '    float beam = exp(-pow((uv.x - x) / w, 2.0));',
        '    float flick = 0.55 + 0.45 * sin(t * (0.4 + 0.25 * f) + f * 3.0);',
        '    col += mix(c1, c2, fract(f * 0.37)) * beam * smoothstep(0.0, 1.0, uv.y) * flick * 0.45; }',
        '  col += c3 * exp(-(1.0 - uv.y) * 6.0) * 0.08;',
        '  gl_FragColor = vec4(col, 1.0); }',
    ],
    stars: [
        'void main(){ vec2 uv = gl_FragCoord.xy / r; vec3 col = bg(uv);',
        '  float neb = fbm(uv * vec2(r.x / r.y, 1.0) * 2.2 + vec2(t * 0.015, t * 0.01));',
        '  col += mix(c1, c2, neb) * pow(neb, 2.6) * 0.75;',
        '  vec2 g = gl_FragCoord.xy / r.y * 36.0; vec2 id = floor(g); vec2 f = fract(g) - 0.5; float h = hash(id);',
        '  if (h > 0.9) { vec2 o = vec2(hash(id + 1.3), hash(id + 7.1)) - 0.5; float d = length(f - o * 0.6);',
        '    float tw = 0.45 + 0.55 * sin(t * (0.8 + h * 2.5) + h * 40.0);',
        '    col += mix(vec3(1.0), c3, 0.3) * smoothstep(0.1, 0.0, d) * tw; }',
        '  gl_FragColor = vec4(col, 1.0); }',
    ],
    bubbles: [
        'void main(){ vec2 uv = gl_FragCoord.xy / r; vec2 p = (gl_FragCoord.xy - 0.5 * r) / r.y; vec3 col = bg(uv);',
        '  for (int i = 0; i < 6; i++) { float f = float(i);',
        '    vec2 c = vec2(sin(t * 0.11 * (1.0 + f * 0.3) + f * 1.7) * 0.75, cos(t * 0.09 * (1.0 + f * 0.25) + f * 2.3) * 0.4);',
        '    float d = length(p - c);',
        '    vec3 k = mod(f, 3.0) < 1.0 ? c1 : (mod(f, 3.0) < 2.0 ? c2 : c3);',
        '    col += k * exp(-d * d * 8.0) * 0.2; }',
        '  gl_FragColor = vec4(col, 1.0); }',
    ],
};

const VERTEX = 'attribute vec2 p; void main(){ gl_Position = vec4(p, 0.0, 1.0); }';

function rotateHue(rgb: Rgb, degrees: number): Rgb {
    const [r, g, b] = rgb.map((c) => c / 255);
    const max = Math.max(r, g, b);
    const min = Math.min(r, g, b);
    let h = 0;
    let s = 0;
    const l = (max + min) / 2;
    if (max !== min) {
        const d = max - min;
        s = l > 0.5 ? d / (2 - max - min) : d / (max + min);
        if (max === r) h = (g - b) / d + (g < b ? 6 : 0);
        else if (max === g) h = (b - r) / d + 2;
        else h = (r - g) / d + 4;
        h /= 6;
    }
    h = (h + degrees / 360 + 1) % 1;
    if (s === 0) return [l * 255, l * 255, l * 255].map(Math.round) as Rgb;
    const f = (p: number, q: number, t: number) => {
        if (t < 0) t += 1;
        if (t > 1) t -= 1;
        if (t < 1 / 6) return p + (q - p) * 6 * t;
        if (t < 1 / 2) return q;
        if (t < 2 / 3) return p + (q - p) * (2 / 3 - t) * 6;

        return p;
    };
    const q = l < 0.5 ? l * (1 + s) : l + s - l * s;
    const p = 2 * l - q;

    return [f(p, q, h + 1 / 3), f(p, q, h), f(p, q, h - 1 / 3)].map((v) => Math.round(v * 255)) as Rgb;
}

/** The three colours an effect is painted with: the accent and two neighbours on the colour wheel (greys stay grey). */
export function palette(accent: Rgb): [Rgb, Rgb, Rgb] {
    const [r, g, b] = accent;
    if (Math.max(r, g, b) - Math.min(r, g, b) < 12) {
        return [accent, [99, 99, 102], [174, 174, 178]];
    }

    return [accent, rotateHue(accent, 48), rotateHue(accent, -42)];
}

interface Program {
    program: WebGLProgram;
    a: number;
    u: Record<'r' | 't' | 'c1' | 'c2' | 'c3', WebGLUniformLocation | null>;
}

/** A small WebGL painter for one canvas, with one program per effect, built when first needed. */
export class Painter {
    private readonly gl: WebGLRenderingContext | null;
    private readonly programs = new Map<Effect, Program | null>();
    private buffer: WebGLBuffer | null = null;

    constructor(canvas: HTMLCanvasElement) {
        this.gl = canvas.getContext('webgl', { antialias: false, alpha: false, depth: false, preserveDrawingBuffer: true });
        if (this.gl) {
            this.buffer = this.gl.createBuffer();
            this.gl.bindBuffer(this.gl.ARRAY_BUFFER, this.buffer);
            this.gl.bufferData(this.gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), this.gl.STATIC_DRAW);
        }
    }

    get ready(): boolean {
        return this.gl !== null;
    }

    private program(effect: Effect): Program | null {
        const gl = this.gl;
        if (!gl) return null;
        if (this.programs.has(effect)) return this.programs.get(effect) ?? null;
        const compile = (type: number, source: string) => {
            const shader = gl.createShader(type);
            if (!shader) return null;
            gl.shaderSource(shader, source);
            gl.compileShader(shader);

            return gl.getShaderParameter(shader, gl.COMPILE_STATUS) ? shader : null;
        };
        const vs = compile(gl.VERTEX_SHADER, VERTEX);
        const fs = compile(gl.FRAGMENT_SHADER, COMMON + '\n' + SHADERS[effect].join('\n'));
        const program = vs && fs ? gl.createProgram() : null;
        if (!program || !vs || !fs) {
            this.programs.set(effect, null);

            return null;
        }
        gl.attachShader(program, vs);
        gl.attachShader(program, fs);
        gl.linkProgram(program);
        if (!gl.getProgramParameter(program, gl.LINK_STATUS)) {
            this.programs.set(effect, null);

            return null;
        }
        const built: Program = {
            program,
            a: gl.getAttribLocation(program, 'p'),
            u: {
                r: gl.getUniformLocation(program, 'r'),
                t: gl.getUniformLocation(program, 't'),
                c1: gl.getUniformLocation(program, 'c1'),
                c2: gl.getUniformLocation(program, 'c2'),
                c3: gl.getUniformLocation(program, 'c3'),
            },
        };
        this.programs.set(effect, built);

        return built;
    }

    /** Paints one frame; false when WebGL or the effect is not available. */
    draw(effect: Effect, colors: [Rgb, Rgb, Rgb], time: number): boolean {
        const gl = this.gl;
        const built = this.program(effect);
        if (!gl || !built) return false;
        gl.viewport(0, 0, gl.canvas.width, gl.canvas.height);
        gl.useProgram(built.program);
        gl.bindBuffer(gl.ARRAY_BUFFER, this.buffer);
        gl.enableVertexAttribArray(built.a);
        gl.vertexAttribPointer(built.a, 2, gl.FLOAT, false, 0, 0);
        gl.uniform2f(built.u.r, gl.canvas.width, gl.canvas.height);
        gl.uniform1f(built.u.t, time);
        (['c1', 'c2', 'c3'] as const).forEach((name, i) => {
            gl.uniform3f(built.u[name], colors[i][0] / 255, colors[i][1] / 255, colors[i][2] / 255);
        });
        gl.drawArrays(gl.TRIANGLES, 0, 3);

        return true;
    }

    /** Frees the programs and the buffer, and the context with them. */
    dispose(): void {
        const gl = this.gl;
        if (!gl) return;
        this.programs.forEach((built) => built && gl.deleteProgram(built.program));
        this.programs.clear();
        gl.deleteBuffer(this.buffer);
        gl.getExtension('WEBGL_lose_context')?.loseContext();
    }
}
