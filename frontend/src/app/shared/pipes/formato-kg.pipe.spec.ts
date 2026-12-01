import { describe, it, expect } from 'vitest';
import { FormatoKgPipe } from './formato-kg.pipe';

describe('FormatoKgPipe', () => {
  it('formatea valores numéricos en kilogramos con 2 decimales', () => {
    const pipe = new FormatoKgPipe();
    expect(pipe.transform(145.5)).toContain('145.50 kg');
    expect(pipe.transform(null)).toBe('0.00 kg');
  });
});
