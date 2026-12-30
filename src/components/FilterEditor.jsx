import { speak } from '@wordpress/a11y';
import {
	Button,
	Popover,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { useInstanceId } from '@wordpress/compose';
import {
	Fragment,
	createInterpolateElement,
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _n, _x, sprintf } from '@wordpress/i18n';
import {
	getChoicesOfOldGroup,
	getFilterKind,
	getFilterOptions,
	getSuggestedUsers,
	getUserLabel,
	isOptionChosen,
	searchUsers,
	toggleOption,
} from '../filter-options';
import { getTrackingUrl, numberFormatI18n } from '../functions';
import { DateEditor } from './DateEditor';

// Longer lists get a search field.
const MAX_OPTIONS_WITHOUT_SEARCH = 12;

const isUserFilter = ( kind ) => kind.include === 'users';

/**
 * A radio button or checkbox with its label.
 *
 * @param {Object}         props
 * @param {Element|string} props.label     Label.
 * @param {string}         props.className Class name for the label.
 * @param {boolean}        props.isPartial Whether only some of what a checkbox stands for is chosen.
 */
export function Choice( {
	label,
	className = '',
	isPartial = false,
	...inputProps
} ) {
	const id = useInstanceId( Choice, 'SimpleHistory-filterEditor-choice' );
	const inputRef = useRef( null );

	// There is no attribute for this. The browser removes it on a click, so
	// it is set after every render.
	useEffect( () => {
		inputRef.current.indeterminate = isPartial;
	} );

	return (
		<label
			htmlFor={ id }
			className={ `SimpleHistory-filterEditor__choice ${ className }` }
		>
			<input ref={ inputRef } id={ id } { ...inputProps } />
			{ label }
		</label>
	);
}

/**
 * "is" or "is not".
 *
 * @param {Object}   props
 * @param {string}   props.name       Name of the filter.
 * @param {boolean}  props.isExcluded Whether "is not" is chosen.
 * @param {Function} props.onChange   Called with the new isExcluded.
 */
function IsOrIsNot( { name, isExcluded, onChange } ) {
	const inputName = useInstanceId(
		IsOrIsNot,
		'SimpleHistory-filterEditor-isOrIsNot'
	);

	const renderRadio = ( value, label ) => (
		<Choice
			type="radio"
			name={ inputName }
			label={ label }
			className={ isExcluded === value ? 'is-checked' : '' }
			checked={ isExcluded === value }
			onChange={ () => onChange( value ) }
		/>
	);

	return (
		<fieldset className="SimpleHistory-filterEditor__isOrIsNot">
			<legend className="screen-reader-text">{ name }</legend>
			{ renderRadio(
				false,
				/* translators: as in "User is Anna": show only events that match the filter. */
				_x( 'is', 'filter', 'simple-history' )
			) }
			{ renderRadio(
				true,
				/* translators: as in "User is not Anna": hide events that match the filter. */
				_x( 'is not', 'filter', 'simple-history' )
			) }
		</fieldset>
	);
}

/**
 * Name of the filter, and "is" or "is not" when the filter has both.
 *
 * @param {Object}   props
 * @param {Object}   props.kind       From getFilterKind().
 * @param {string}   props.title      Name of the filter.
 * @param {boolean}  props.isExcluded Whether the filter hides events.
 * @param {Function} props.onChange   Called with the new isExcluded.
 */
function Header( { kind, title, isExcluded, onChange } ) {
	return (
		<div className="SimpleHistory-filterEditor__header">
			<p className="SimpleHistory-filterEditor__title">{ title }</p>
			{ kind.include && kind.exclude && (
				<IsOrIsNot
					name={ title }
					isExcluded={ isExcluded }
					onChange={ onChange }
				/>
			) }
		</div>
	);
}

/**
 * Explains a filter, where its name is not enough.
 *
 * @param {string}      filterId      Name of the filter, e.g. "excludeUsers".
 * @param {Object|null} searchOptions Response from /search-options.
 * @return {string|Element|undefined} Help text.
 */
function getHelp( filterId, searchOptions ) {
	switch ( filterId ) {
		case 'roles':
			return __(
				'Role at the time of the event. Events without a user are not included.',
				'simple-history'
			);
		case 'excludeRoles':
			return __(
				'Role at the time of the event. Events without a user are still shown.',
				'simple-history'
			);
		case 'initiator':
		case 'excludeInitiator':
			return createInterpolateElement(
				__(
					'Who or what caused the event. <a>Learn more<span> about who or what did it (opens in new tab)</span></a>',
					'simple-history'
				),
				{
					a: (
						// eslint-disable-next-line jsx-a11y/anchor-has-content -- createInterpolateElement() adds it.
						<a
							href={ getTrackingUrl(
								'https://simple-history.com/support/what-is-an-initiator/',
								'docs_filters_initiator'
							) }
							target="_blank"
							rel="noopener noreferrer"
						/>
					),
					span: <span className="screen-reader-text" />,
				}
			);
		case 'excludeLoggers':
			return __(
				'Hides events from the loggers you choose. A logger records events in one area, such as plugins or users.',
				'simple-history'
			);
		case 'ip':
			if ( searchOptions?.ip_addresses_end_with_x ) {
				return __(
					'This site hides the last number of IP addresses. Write an x in its place, for example 192.168.1.x.',
					'simple-history'
				);
			}

			return __(
				'Write the address as the log shows it. The last two numbers can be an x, which matches any number, for example 192.168.1.x.',
				'simple-history'
			);
		case 'metadata':
			return __(
				'Finds words in all details stored with the event, such as emails and usernames. Events must contain all the words. May be slow on large sites.',
				'simple-history'
			);
		case 'excludeSearch':
			return __(
				'Hides events that contain all of these words. The log level and logger name are searched too.',
				'simple-history'
			);
		case 'context':
			/* translators: “View event details” and “Event context” are the names used in the event's menu and window. */
			return __(
				"Advanced. Matches a key and its exact value. Write one key:value per line, for example _user_id:1. Events must match every line. To find keys, choose “View event details” in an event's menu and look under “Event context”.",
				'simple-history'
			);
		case 'excludeContext':
			/* translators: “View event details” and “Event context” are the names used in the event's menu and window. */
			return __(
				"Advanced. Matches a key and its exact value. Write one key:value per line, for example _user_id:1. Events that match any line are hidden. To find keys, choose “View event details” in an event's menu and look under “Event context”.",
				'simple-history'
			);
	}
}

/**
 * Number of matching events as text.
 *
 * @param {number|null} count           Number of events, or null while they load.
 * @param {boolean}     hasLoadingError Whether they could not be loaded.
 * @return {string} Text.
 */
export function getCountText( count, hasLoadingError ) {
	if ( count === null ) {
		return hasLoadingError
			? __( 'Could not load events.', 'simple-history' )
			: __( 'Updating…', 'simple-history' );
	}

	return count === 0
		? __( 'No matching events', 'simple-history' )
		: sprintf(
				/* translators: %s: number of events. */
				_n(
					'%s matching event',
					'%s matching events',
					count,
					'simple-history'
				),
				numberFormatI18n( count )
		  );
}

/**
 * Number of matching events and "Done", for an editor whose changes are used at once.
 *
 * @param {Object}      props
 * @param {number|null} props.eventsCount     Number of matching events, or null while they load.
 * @param {boolean}     props.hasLoadingError Whether the events could not be loaded.
 * @param {Function}    props.onDone          Called when done.
 */
export function Footer( { eventsCount, hasLoadingError, onDone } ) {
	return (
		<div className="SimpleHistory-filterEditor__footer">
			{ /* Screen readers are told by the row of filters. */ }
			<span>{ getCountText( eventsCount, hasLoadingError ) }</span>
			<Button variant="secondary" onClick={ () => onDone() }>
				{ __( 'Done', 'simple-history' ) }
			</Button>
		</div>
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
 * Users to choose from before anything is typed.
 *
 * @param {boolean} isEnabled Whether to load them.
 * @return {Array} Users, empty until they are loaded and when they can't be.
 */
function useSuggestedUsers( isEnabled ) {
	const [ users, setUsers ] = useState( [] );

	useEffect( () => {
		if ( ! isEnabled ) {
			return;
		}

		let isCurrent = true;

		getSuggestedUsers().then(
			( suggested ) => isCurrent && setUsers( suggested ),
			() => {
				// They can still be searched for.
			}
		);

		return () => {
			isCurrent = false;
		};
	}, [ isEnabled ] );

	return users;
}

/**
 * Editor for a filter with a list of values. Changes are used at once.
 *
 * @param {Object}      props
 * @param {string}      props.filterId        Name of the filter, e.g. "excludeUsers".
 * @param {Object}      props.kind            From getFilterKind().
 * @param {string}      props.title           Name of the filter.
 * @param {string[]}    props.values          The filter's values as text.
 * @param {Object}      props.filters         Filters in use.
 * @param {Object|null} props.searchOptions   Response from /search-options.
 * @param {number|null} props.eventsCount     Number of matching events, or null while they load.
 * @param {boolean}     props.hasLoadingError Whether the events could not be loaded.
 * @param {Function}    props.onChange        Called with the filters to change and the filter to go on editing.
 * @param {Function}    props.onDone          Called when done.
 */
function ListEditor( {
	filterId,
	kind,
	title,
	values,
	filters,
	searchOptions,
	eventsCount,
	hasLoadingError,
	onChange,
	onDone,
} ) {
	const { include, exclude, getKey } = kind;
	const isExcluded = filterId === exclude;
	const isUsers = isUserFilter( kind );
	const [ searchText, setSearchText ] = useState( '' );
	const searchRef = useRef( null );
	const { users, status } = useUserSearch( searchText, isUsers );
	const suggestedUsers = useSuggestedUsers( isUsers );
	const isSuggesting = isUsers && searchText.trim().length < 2;
	const listedUsers = isSuggesting ? suggestedUsers : users;
	// A chosen user stays in the list when the search that found it is gone.
	const [ avatars, setAvatars ] = useState( {} );

	useEffect( () => {
		setAvatars( ( previous ) => ( {
			...previous,
			...Object.fromEntries(
				[ ...suggestedUsers, ...users ].map(
					( { user, avatarUrl } ) => [ user.id, avatarUrl ]
				)
			),
		} ) );
	}, [ suggestedUsers, users ] );
	// What the other of "is" and "is not" already held when this filter was
	// added to it, to tell them apart when switching back.
	const [ joined, setJoined ] = useState( null );

	const options = useMemo(
		() => getFilterOptions( kind, searchOptions ),
		[ kind, searchOptions ]
	);
	const hasSearch = isUsers || options.length > MAX_OPTIONS_WITHOUT_SEARCH;

	// The chosen values, also those that are not among the options, such as
	// the role of a plugin that is gone.
	const toOption = ( item, label = item.value ?? item ) =>
		options.find( ( option ) => option.key === getKey( item ) ) ?? {
			key: getKey( item ),
			label,
			item,
		};
	const toOptions = ( items, labels = [] ) => {
		const byKey = new Map();

		items
			.flatMap( ( item, index ) => {
				const option = toOption( item, labels[ index ] );
				const choices = options.includes( option )
					? []
					: getChoicesOfOldGroup( options, item );

				return choices.length > 0 ? choices : option;
			} )
			.forEach( ( option ) => byKey.set( option.key, option ) );

		return [ ...byKey.values() ];
	};
	const selected = toOptions( filters[ filterId ], values );
	const selectedKeys = selected.map( ( { key } ) => key );

	// Everything chosen since the editor was opened stays in the list, so a
	// value can be unticked and ticked again.
	const [ chosen, setChosen ] = useState( selected );
	const chosenKeys = chosen.map( ( { key } ) => key );
	const isUnknown = ( { key } ) =>
		! options.some( ( option ) => option.key === key );
	const search = searchText.trim().toLowerCase();
	// Words in any order: "plugin activated" finds "Activated plugins".
	const words = search.split( /\s+/ );
	const isMatch = ( { label } ) =>
		isUsers ||
		words.every( ( word ) => label.toLowerCase().includes( word ) );

	const found = isUsers
		? listedUsers.map( ( { user } ) =>
				toOption( user, getUserLabel( user, searchOptions ) )
		  )
		: options;

	// Chosen values are first in a long list, to be seen without scrolling.
	// A group and its choices move together.
	const getTopKey = ( { key, groupKey } ) => groupKey ?? key;
	const topKeys = hasSearch ? chosen.map( getTopKey ) : [];
	const isFirst = ( option ) => topKeys.includes( getTopKey( option ) );
	const listed = found.filter(
		( option ) =>
			! isUnknown( option ) || ! chosenKeys.includes( option.key )
	);

	const rows = [
		...chosen
			.filter( isUnknown )
			.map(
				( option ) =>
					selected.find( ( { key } ) => key === option.key ) ?? option
			),
		...listed.filter( isFirst ),
		...listed.filter( ( option ) => ! isFirst( option ) ),
	].filter( isMatch );

	const firstSuggestedKey =
		isSuggesting &&
		found.find( ( { key } ) => ! chosenKeys.includes( key ) )?.key;

	const renderLabel = ( { key, label, tag } ) => {
		if ( tag ) {
			return (
				<span
					className={ `SimpleHistoryLogitem--logleveltag SimpleHistoryLogitem--logleveltag-${ tag }` }
				>
					{ label }
				</span>
			);
		}

		if ( ! isUsers ) {
			return label;
		}

		return (
			<>
				{ avatars[ key ] ? (
					<img
						className="SimpleHistory-filterEditor__avatar"
						src={ avatars[ key ] }
						alt=""
					/>
				) : (
					<span className="SimpleHistory-filterEditor__avatar" />
				) }
				<span>{ label }</span>
			</>
		);
	};

	const toItems = ( list, asExcluded ) =>
		list.map( ( option ) =>
			asExcluded ? option.excludedItem ?? option.item : option.item
		);

	const keepListed = ( list ) =>
		setChosen( [
			...chosen,
			...list.filter( ( { key } ) => ! chosenKeys.includes( key ) ),
		] );

	const handleSearch = ( text ) => {
		setSearchText( text );
		keepListed( selected );
	};

	const handleToggle = ( option ) => {
		const next = toggleOption( options, selected, option );

		onChange( { [ filterId ]: toItems( next, isExcluded ) }, filterId );
	};

	// Ready for the next name.
	const selectSearchText = () => {
		searchRef.current?.focus();
		searchRef.current?.select();
	};

	// Enter chooses the only match.
	const handleSearchKeyDown = ( event ) => {
		if ( event.key !== 'Enter' || event.nativeEvent.isComposing ) {
			return;
		}

		event.preventDefault();

		const matches = found.filter( isMatch );
		const isReady = search && ( ! isUsers || status === 'done' );

		if (
			isReady &&
			matches.length === 1 &&
			! isOptionChosen( selectedKeys, matches[ 0 ] )
		) {
			handleToggle( matches[ 0 ] );
			selectSearchText();
		}
	};

	const joinedText = sprintf(
		/* translators: %s: name of a filter, e.g. "Log level". Shown when the values of "Log level is" and "Log level is not" become one filter. */
		__( 'Combined with the other "%s" filter.', 'simple-history' ),
		title
	);

	const handleIsOrIsNot = ( nextIsExcluded ) => {
		const nextId = nextIsExcluded ? exclude : include;
		const others = toOptions( filters[ nextId ] );
		const otherKeys = others.map( ( { key } ) => key );

		// Switching back: leave the values that were there before.
		const staying = selected.filter( ( { key } ) =>
			joined?.otherKeys.includes( key )
		);
		const moving = selected.filter(
			( { key } ) =>
				! joined ||
				joined.ownKeys.includes( key ) ||
				! joined.otherKeys.includes( key )
		);
		const next = [
			...others.filter( ( { key } ) => ! selectedKeys.includes( key ) ),
			...moving,
		];

		const isJoining = ! joined && others.length > 0;

		if ( isJoining ) {
			speak( joinedText );
		}

		setJoined( isJoining ? { ownKeys: selectedKeys, otherKeys } : null );
		keepListed( next );
		onChange(
			{
				[ filterId ]: toItems( staying, isExcluded ),
				[ nextId ]: toItems( next, nextIsExcluded ),
			},
			nextId
		);
	};

	let message = '';

	if ( status === 'loading' ) {
		message = __( 'Searching…', 'simple-history' );
	} else if ( status === 'error' ) {
		message = __(
			'Could not search for users. Try again.',
			'simple-history'
		);
	} else if ( isUsers && status === 'done' && users.length === 0 ) {
		message = __( 'No users found.', 'simple-history' );
	} else if ( ! isUsers && search && rows.length === 0 ) {
		message = kind.getNothingFoundText?.();
	}

	// Seen on screen, so only for screen readers.
	const foundCount = isUsers ? users.length : rows.length;
	const help = getHelp( filterId );
	const hasFound =
		! message && ( isUsers ? status === 'done' : Boolean( search ) );

	return (
		<>
			<Header
				kind={ kind }
				title={ title }
				isExcluded={ isExcluded }
				onChange={ handleIsOrIsNot }
			/>
			{ help && (
				<p className="SimpleHistory-filterEditor__help">{ help }</p>
			) }
			{ joined && (
				<p className="SimpleHistory-filterEditor__help">
					{ joinedText }
				</p>
			) }
			{ hasSearch && (
				<TextControl
					__nextHasNoMarginBottom
					label={
						isUsers
							? __( 'Find users to add', 'simple-history' )
							: kind.getSearchLabel?.() ??
							  __( 'Search', 'simple-history' )
					}
					help={
						isUsers
							? __(
									'Type at least two characters of a name or email.',
									'simple-history'
							  )
							: undefined
					}
					value={ searchText }
					onChange={ handleSearch }
					onKeyDown={ handleSearchKeyDown }
					ref={ searchRef }
					autoComplete="off"
				/>
			) }
			<div className="SimpleHistory-filterEditor__options">
				{ rows.map( ( option ) => {
					// Under its group, except when it is listed without it.
					const isChild = option.isGroup === false && ! search;
					const isChecked = isOptionChosen( selectedKeys, option );
					const isPartial =
						! isChecked &&
						selected.some(
							( { groupKey } ) => groupKey === option.key
						);

					return (
						<Fragment key={ option.key }>
							{ option.key === firstSuggestedKey && (
								<p className="SimpleHistory-filterEditor__optionsHeading">
									{ __(
										'You and the most active users',
										'simple-history'
									) }
								</p>
							) }
							<Choice
								type="checkbox"
								label={ renderLabel( option ) }
								className={ [
									option.isGroup && 'is-group',
									isChild && 'is-child',
								]
									.filter( Boolean )
									.join( ' ' ) }
								checked={ isChecked }
								isPartial={ isPartial }
								onChange={ ( event ) => {
									handleToggle( option );

									// Not with the keyboard, where the next
									// checkbox is one Tab away.
									if (
										isUsers &&
										search &&
										! event.target.matches(
											':focus-visible'
										)
									) {
										selectSearchText();
									}
								} }
							/>
						</Fragment>
					);
				} ) }
			</div>
			<div role="status">
				{ message }
				{ hasFound && (
					<span className="screen-reader-text">
						{ sprintf(
							/* translators: %d: number of values found in a list. */
							_n(
								'%d found',
								'%d found',
								foundCount,
								'simple-history'
							),
							foundCount
						) }
					</span>
				) }
			</div>
			<Footer
				eventsCount={ eventsCount }
				hasLoadingError={ hasLoadingError }
				onDone={ onDone }
			/>
		</>
	);
}

/**
 * Editor for a filter that is a text. The text is used when leaving the editor.
 *
 * @param {Object}   props
 * @param {string}   props.filterId          Name of the filter, e.g. "metadata".
 * @param {Object}   props.kind              From getFilterKind().
 * @param {string}   props.title             Name of the filter.
 * @param {Object}   props.filters           Filters in use.
 * @param {Object}   props.searchOptions     Response from /search-options, or null.
 * @param {Object}   props.getTextChangesRef Set to a function that says what the text changes.
 * @param {Object}   props.draft             A text to go on with, that could not be used before.
 * @param {Function} props.onSideChange      Called with the name of the filter when "is" or "is not" is chosen.
 * @param {Function} props.onDone            Called when the text is to be used.
 * @param {Function} props.onCancel          Called when it is not.
 */
function TextEditor( {
	filterId,
	kind,
	title,
	filters,
	searchOptions,
	getTextChangesRef,
	draft,
	onSideChange,
	onDone,
	onCancel,
} ) {
	const { include, exclude, isMultiline } = kind;
	const [ text, setText ] = useState( draft?.text ?? filters[ filterId ] );
	const [ isExcluded, setIsExcluded ] = useState(
		( draft?.id ?? filterId ) === exclude
	);
	const [ error, setError ] = useState( draft?.error ?? '' );
	const fieldRef = useRef( null );
	const Control = isMultiline ? TextareaControl : TextControl;

	const nextId = isExcluded ? exclude : include;

	const withDraft = ( nextError ) => ( {
		error: nextError,
		draft: { text, id: nextId, error: nextError },
	} );

	// The filters to change and the name of the edited one, or an error.
	const getTextChanges = () => {
		if ( nextId === filterId && text === filters[ filterId ] ) {
			return {};
		}

		const ownError = kind.getError?.( text.trim() );

		if ( ownError ) {
			return withDraft( ownError );
		}

		const others = nextId === filterId ? '' : filters[ nextId ];
		let nextText = text.trim();

		// The same line in both is no problem.
		if ( others ) {
			nextText = [
				...new Set(
					`${ others }\n${ nextText }`
						.split( '\n' )
						.map( ( line ) => line.trim() )
						.filter( Boolean )
				),
			].join( '\n' );
		}

		if ( others && kind.getError?.( nextText ) ) {
			return withDraft( kind.getCombinedError() );
		}

		return {
			changes: { [ filterId ]: '', [ nextId ]: nextText },
			nextId,
		};
	};

	useEffect( () => {
		getTextChangesRef.current = getTextChanges;

		return () => {
			getTextChangesRef.current = null;
		};
	} );

	const handleSubmit = ( event ) => {
		event.preventDefault();

		const { error: nextError = '' } = getTextChanges();

		setError( nextError );

		if ( nextError ) {
			fieldRef.current?.focus();
		} else {
			onDone();
		}
	};

	return (
		<form onSubmit={ handleSubmit }>
			<Header
				kind={ kind }
				title={ title }
				isExcluded={ isExcluded }
				onChange={ ( value ) => {
					setIsExcluded( value );
					onSideChange( value ? exclude : include );
				} }
			/>
			<Control
				ref={ fieldRef }
				__nextHasNoMarginBottom
				label={ title }
				hideLabelFromVision
				help={ getHelp( nextId, searchOptions ) }
				aria-invalid={ Boolean( error ) }
				value={ text }
				onChange={ setText }
				{ ...( isMultiline ? { rows: 2 } : {} ) }
			/>
			<div role="alert" className="SimpleHistory-filterEditor__error">
				{ error }
			</div>
			<div className="SimpleHistory-filterEditor__footer">
				<Button variant="tertiary" onClick={ onCancel }>
					{ __( 'Cancel', 'simple-history' ) }
				</Button>
				<Button variant="secondary" type="submit">
					{ __( 'Apply', 'simple-history' ) }
				</Button>
			</div>
		</form>
	);
}

/**
 * Small window under a chip in the row of active filters, to change its filter.
 *
 * @param {Object}      props
 * @param {Element}     props.anchor            Element to open under.
 * @param {string}      props.filterId          Name of the filter, e.g. "excludeUsers".
 * @param {string}      props.label             Text before the values in the chip.
 * @param {string[]}    props.values            The filter's values as text.
 * @param {Object}      props.filters           Filters in use.
 * @param {Object|null} props.searchOptions     Response from /search-options.
 * @param {Array}       props.dateOptionGroups  Groups of dates to choose from.
 * @param {number|null} props.eventsCount       Number of matching events, or null while they load.
 * @param {boolean}     props.hasLoadingError   Whether the events could not be loaded.
 * @param {Object}      props.getTextChangesRef Set to a function that says what leaving a text changes.
 * @param {Object}      props.draft             A text to go on with, that could not be used before.
 * @param {Function}    props.onSideChange      Called with the name of the filter when "is" or "is not" is chosen for a text.
 * @param {Function}    props.onChange          Called with the filters to change and the filter to go on editing.
 * @param {Function}    props.onDone            Called when done from inside, with the filters still to change, if any.
 * @param {Function}    props.onCancel          Called when closed without using the text.
 * @param {Function}    props.onFocusOutside    Called when something else on the page is used.
 */
export function FilterEditor( {
	anchor,
	filterId,
	label,
	values,
	filters,
	searchOptions,
	dateOptionGroups,
	eventsCount,
	hasLoadingError,
	getTextChangesRef,
	draft,
	onSideChange,
	onChange,
	onDone,
	onCancel,
	onFocusOutside,
} ) {
	// Start with what the window is for: the search field, the text or the
	// first choice, not "is". Popover leaves focus that is already inside.
	const focusFirstField = useCallback( ( content ) => {
		const field =
			content?.querySelector(
				'.SimpleHistory-dateEditor input:checked'
			) ??
			content?.querySelector(
				'input[type="text"], textarea, input[type="checkbox"], .SimpleHistory-dateEditor :is(input, button)'
			);

		// The window is not in its place yet, so the page would scroll to the
		// wrong one.
		field?.focus( { preventScroll: true } );

		// A chosen month can be far down in its list.
		const list = field?.closest( '.SimpleHistory-filterEditor__options' );

		if ( field?.checked && list ) {
			list.scrollTop =
				field.getBoundingClientRect().top -
				list.getBoundingClientRect().top -
				list.clientHeight / 2;
		}
	}, [] );

	const kind = getFilterKind( filterId );
	// A filter with only one side has no "is" or "is not" to say which.
	const title =
		kind.include && kind.exclude
			? kind.getName()
			: kind.getMenuName?.() ?? label;

	return (
		<Popover
			anchor={ anchor }
			placement="bottom-start"
			offset={ 4 }
			flip={ false }
			shift
			animate={ false }
			role="dialog"
			aria-label={ title }
			className="SimpleHistory-filterEditor SimpleHistory-filterPopover"
			onClose={ onCancel }
			onFocusOutside={ onFocusOutside }
		>
			<div
				className="SimpleHistory-filterEditor__content"
				ref={ focusFirstField }
			>
				{ kind.isDate && (
					<DateEditor
						title={ title }
						filters={ filters }
						searchOptions={ searchOptions }
						dateOptionGroups={ dateOptionGroups }
						eventsCount={ eventsCount }
						hasLoadingError={ hasLoadingError }
						onChange={ onChange }
						onDone={ onDone }
					/>
				) }
				{ kind.getKey && (
					<ListEditor
						filterId={ filterId }
						kind={ kind }
						title={ title }
						values={ values }
						filters={ filters }
						searchOptions={ searchOptions }
						eventsCount={ eventsCount }
						hasLoadingError={ hasLoadingError }
						onChange={ onChange }
						onDone={ onDone }
					/>
				) }
				{ ! kind.isDate && ! kind.getKey && (
					<TextEditor
						filterId={ filterId }
						kind={ kind }
						title={ title }
						filters={ filters }
						searchOptions={ searchOptions }
						getTextChangesRef={ getTextChangesRef }
						draft={ draft }
						onSideChange={ onSideChange }
						onDone={ onDone }
						onCancel={ onCancel }
					/>
				) }
			</div>
		</Popover>
	);
}
