import { NeuInput } from './NeuInput';
import type { ComponentProps } from 'react';

type Props = Omit<ComponentProps<typeof NeuInput>, 'variant' | 'currency'>;

/** Multi-line underline input: the `multiline` variant of NeuInput, kept under its historical name. */
export function NeuTextArea(props: Props) {
  return <NeuInput {...props} variant="multiline" />;
}
