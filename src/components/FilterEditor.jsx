import {
	Button,
	Popover,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { useInstanceId } from '@wordpress/compose';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	getFilterKind,
	getFilterOptions,
	searchUsers,
} from '../filter-options';

// Longer lists get a search field.
const MAX_OPTIONS_WITHOUT_SEARCH = 12;

const isUserFilter = ( kind ) => kind.include === 'users';

/**
 * A radio button or checkbox with its label.
 *
 * @param {Object} props
 * @param {string} props.label     Label.
 * @param {string} props.className Class name for the label.
 */
function Choice( { label, className = '', ...inputProps } ) {
	const id = useInstanceId( Choice, 'SimpleHistory-filterEditor-choice' );

	return (
		<label
			htmlFor={ id }
			className={ `SimpleHistory-filterEditor__choice ${ className }` }
		>
			<input id={ id } { ...inputProps } />
			{ label }
		</label>
	);
}

/**
 * "is" or "is not".
 *
 * @param {Object}   props
 * @param {boolean}  props.isExcluded Whether "is not" is chosen.
 * @param {Function} props.onChange   Called with the new isExcluded.
 */
function IsOrIsNot( { isExcluded, onChange } ) {
	const name = useInstanceId(
		IsOrIsNot,
		'SimpleHistory-filterEditor-isOrIsNot'
	);

	const renderRadio = ( value, label ) => (
		<Choice
			type="radio"
			name={ name }
			label={ label }
			checked={ isExcluded === value }
			onChange={ () => onChange( value ) }
		/>
	);

	return (
		<fieldset className="SimpleHistory-filterEditor__isOrIsNot">
			<legend className="screen-reader-text">
				{ __( 'Show or hide matching events', 'simple-history' ) }
			</legend>
			{ renderRadio(
				false,
				/* translators: as in "User is Anna": show only events that match the filter. */
				__( 'is', 'simple-history' )
			) }
			{ renderRadio(
				true,
				/* translators: as in "User is not Anna": hide events that match the filter. */
				__( 'is not', 'simple-history' )
			) }
		</fieldset>
	);
}

/**
 * Search for users while typing.
 *
 * @param {string}  searchText Text to look for.
 * @param {boolean} isEnabled  Whether to search at all.
 * @return {{users: Array, status: string}} Users found, and "idle", "loading", "done" or "error".
 */
function useUserSearch( searchText, isEnabled ) {
	const [ result, setResult ] = useState( { users: [], status: 'idle' } );
	const text = searchText.trim();

	useEffect( () => {
		if ( ! isEnabled || text.length < 2 ) {
			setResult( { users: [], status: 'idle' } );
			return;
		}

		let isCurrent = true;

		const finish = ( nextResult ) => {
			if ( isCurrent ) {
				setResult( nextResult );
			}
		};

		setResult( ( previous ) => ( { ...previous, status: 'loading' } ) );

		const timeout = setTimeout( () => {
			searchUsers( text ).then(
				( users ) => finish( { users, status: 'done' } ),
				() => finish( { users: [], status: 'error' } )
			);
		}, 250 );

		return () => {
			isCurrent = false;
			clearTimeout( timeout );
		};
	}, [ text, isEnabled ] );

	return result;
}

/**
 * Editor for a filter with a list of values. Changes are used at once.
 *
 * @param {Object}      props
 * @param {string}      props.filterId      Name of the filter, e.g. "excludeUsers".
 * @param {Object}      props.kind          From getFilterKind().
 * @param {string[]}    props.values        The filter's values as text.
 * @param {Object}      props.filters       Filters in use.
 * @param {Object|null} props.searchOptions Response from /search-options.
 * @param {Function}    props.onChange      Called with the filters to change and the filter to go on editing.
 */
function ListEditor( {
	filterId,
	kind,
	values,
	filters,
	searchOptions,
	onChange,
} ) {
	const { include, exclude, getKey } = kind;
	const isExcluded = filterId === exclude;
	const isUsers = isUserFilter( kind );
	const [ searchText, setSearchText ] = useState( '' );
	const { users, status } = useUserSearch( searchText, isUsers );

	const options = useMemo(
		() => getFilterOptions( kind, searchOptions ),
		[ kind, searchOptions ]
	);
	const hasSearch = isUsers || options.length > MAX_OPTIONS_WITHOUT_SEARCH;

	// The chosen values, also those that are not among the options, such as
	// the role of a plugin that is gone.
	const toOption = ( item, label ) =>
		options.find( ( option ) => option.key === getKey( item ) ) ?? {
			key: getKey( item ),
			label,
			item,
		};
	const selected = filters[ filterId ].map( ( item, index ) =>
		toOption( item, values[ index ] )
	);
	const selectedKeys = selected.map( ( { key } ) => key );

	// Everything chosen since the editor was opened stays in the list, so a
	// value can be unticked and ticked again.
	const [ chosen, setChosen ] = useState( selected );
	const chosenKeys = chosen.map( ( { key } ) => key );
	const isUnknown = ( { key } ) =>
		! options.some( ( option ) => option.key === key );
	const search = searchText.trim().toLowerCase();

	const found = isUsers
		? users.map( ( user ) => toOption( user, user.value ) )
		: options;

	// Chosen values are first in a long list, to be seen without scrolling.
	const rows = [
		...( hasSearch ? chosen : chosen.filter( isUnknown ) ),
		...( hasSearch
			? found.filter( ( { key } ) => ! chosenKeys.includes( key ) )
			: found ),
	].filter(
		( { label } ) =>
			isUsers || ! search || label.toLowerCase().includes( search )
	);

	const toItems = ( list, asExcluded ) =>
		list.map( ( option ) =>
			asExcluded ? option.excludedItem ?? option.item : option.item
		);

	const handleSearch = ( text ) => {
		setSearchText( text );
		setChosen( [
			...chosen,
			...selected.filter( ( { key } ) => ! chosenKeys.includes( key ) ),
		] );
	};

	const handleToggle = ( option ) => {
		const next = selectedKeys.includes( option.key )
			? selected.filter( ( { key } ) => key !== option.key )
			: [ ...selected, option ];

		onChange( { [ filterId ]: toItems( next, isExcluded ) }, filterId );
	};

	const handleIsOrIsNot = ( nextIsExcluded ) => {
		const nextId = nextIsExcluded ? exclude : include;

		// Keep what the other filter already holds.
		const others = filters[ nextId ].filter(
			( item ) => ! selectedKeys.includes( getKey( item ) )
		);

		onChange(
			{
				[ filterId ]: [],
				[ nextId ]: [
					...others,
					...toItems( selected, nextIsExcluded ),
				],
			},
			nextId
		);
	};

	let message = '';

	if ( status === 'loading' ) {
		message = __( 'Searching…', 'simple-history' );
	} else if ( status === 'error' ) {
		message = __( 'Could not search for users.', 'simple-history' );
	} else if ( isUsers && status === 'done' && users.length === 0 ) {
		message = __( 'No users found.', 'simple-history' );
	} else if ( ! isUsers && search && rows.length === 0 ) {
		message = __( 'Nothing found.', 'simple-history' );
	}

	return (
		<>
			{ include && exclude && (
				<IsOrIsNot
					isExcluded={ isExcluded }
					onChange={ handleIsOrIsNot }
				/>
			) }
			{ hasSearch && (
				<TextControl
					__nextHasNoMarginBottom
					label={
						isUsers
							? __( 'Find users to add', 'simple-history' )
							: __( 'Search in the list', 'simple-history' )
					}
					value={ searchText }
					onChange={ handleSearch }
					autoComplete="off"
				/>
			) }
			<div className="SimpleHistory-filterEditor__options">
				{ rows.map( ( option ) => (
					<Choice
						key={ option.key }
						type="checkbox"
						label={ option.label }
						className={ option.isGroup ? 'is-group' : '' }
						checked={ selectedKeys.includes( option.key ) }
						onChange={ () => handleToggle( option ) }
					/>
				) ) }
			</div>
			<div role="status">{ message }</div>
		</>
	);
}

/**
 * Editor for a filter that is a text.
 *
 * @param {Object}   props
 * @param {string}   props.filterId Name of the filter, e.g. "metadata".
 * @param {Object}   props.kind     From getFilterKind().
 * @param {string}   props.label    Name of the filter as text.
 * @param {Object}   props.filters  Filters in use.
 * @param {Function} props.onApply  Called with the filters to change and the name of the edited filter.
 */
function TextEditor( { filterId, kind, label, filters, onApply } ) {
	const { include, exclude, isMultiline } = kind;
	const [ text, setText ] = useState( filters[ filterId ] );
	const [ isExcluded, setIsExcluded ] = useState( filterId === exclude );
	const Control = isMultiline ? TextareaControl : TextControl;

	const handleSubmit = ( event ) => {
		event.preventDefault();

		const nextId = isExcluded ? exclude : include;
		const others = nextId === filterId ? '' : filters[ nextId ];

		onApply(
			{
				[ filterId ]: '',
				[ nextId ]: [ others, text.trim() ]
					.filter( Boolean )
					.join( '\n' ),
			},
			nextId
		);
	};

	return (
		<form onSubmit={ handleSubmit }>
			{ include && exclude && (
				<IsOrIsNot
					isExcluded={ isExcluded }
					onChange={ setIsExcluded }
				/>
			) }
			<Control
				__nextHasNoMarginBottom
				label={ label }
				help={
					isMultiline
						? __( 'One key:value pair per line.', 'simple-history' )
						: undefined
				}
				value={ text }
				onChange={ setText }
			/>
			<Button variant="secondary" type="submit">
				{ __( 'Apply', 'simple-history' ) }
			</Button>
		</form>
	);
}

/**
 * Small window under a chip in the row of active filters, to change its filter.
 *
 * @param {Object}      props
 * @param {Element}     props.anchor         Element to open under.
 * @param {string}      props.filterId       Name of the filter, e.g. "excludeUsers".
 * @param {string}      props.label          Name of the filter as text.
 * @param {string[]}    props.values         The filter's values as text.
 * @param {Object}      props.filters        Filters in use.
 * @param {Object|null} props.searchOptions  Response from /search-options.
 * @param {Function}    props.onChange       Called with the filters to change and the filter to go on editing.
 * @param {Function}    props.onApply        As onChange, when the editor is done.
 * @param {Function}    props.onClose        Called when closed with the keyboard.
 * @param {Function}    props.onFocusOutside Called when something else on the page is used.
 */
export function FilterEditor( {
	anchor,
	filterId,
	label,
	values,
	filters,
	searchOptions,
	onChange,
	onApply,
	onClose,
	onFocusOutside,
} ) {
	const kind = getFilterKind( filterId );
	// "Users" and "User is not" are the same window, so it keeps its name.
	const nameRef = useRef( label );

	return (
		<Popover
			anchor={ anchor }
			placement="bottom-start"
			offset={ 6 }
			shift
			animate={ false }
			role="dialog"
			aria-label={ nameRef.current }
			className="SimpleHistory-filterEditor"
			onClose={ onClose }
			onFocusOutside={ onFocusOutside }
		>
			<div className="SimpleHistory-filterEditor__content">
				{ kind.getKey ? (
					<ListEditor
						filterId={ filterId }
						kind={ kind }
						values={ values }
						filters={ filters }
						searchOptions={ searchOptions }
						onChange={ onChange }
					/>
				) : (
					<TextEditor
						filterId={ filterId }
						kind={ kind }
						label={ nameRef.current }
						filters={ filters }
						onApply={ onApply }
					/>
				) }
			</div>
		</Popover>
	);
}
