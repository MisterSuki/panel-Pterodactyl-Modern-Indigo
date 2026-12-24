import { Alert, Button, PageContentBlock, type ScreenComponentProps } from '@pterodactyl/sdk';
import { Component, type ComponentType, type ErrorInfo, type ReactNode } from 'react';

type Loader = () => Promise<{ default: ComponentType<ScreenComponentProps> }>;

/** What went wrong, said on the page itself, with the reason, instead of the panel's general message. */
function Failure({ error }: { error: unknown }) {
    const message = error instanceof Error ? `${error.name}: ${error.message}` : String(error);
    return (
        <PageContentBlock title='Assistant'>
            <Alert type='danger'>
                <span className='mast:block'>L’assistant n’a pas pu s’afficher. Raison :</span>
                <code className='mast:mt-2 mast:block mast:break-all mast:text-xs'>{message}</code>
            </Alert>
            <div className='mast:mt-4'>
                <Button onClick={() => window.location.reload()}>Recharger la page</Button>
            </div>
        </PageContentBlock>
    );
}

class Boundary extends Component<{ children: ReactNode }, { error: unknown }> {
    state = { error: null as unknown };

    static getDerivedStateFromError(error: unknown) {
        return { error };
    }

    componentDidCatch(error: unknown, info: ErrorInfo) {
        console.error('[mi-assistant]', error, info.componentStack);
    }

    render() {
        return this.state.error ? <Failure error={this.state.error} /> : this.props.children;
    }
}

/** A screen whose loading and drawing errors are shown with their reason. */
export function safeScreen(load: Loader): Loader {
    return () =>
        load().then(
            ({ default: Screen }) => ({
                default: (props: ScreenComponentProps) => (
                    <Boundary>
                        <Screen {...props} />
                    </Boundary>
                ),
            }),
            (error: unknown) => {
                console.error('[mi-assistant]', error);
                return { default: () => <Failure error={error} /> };
            },
        );
}
