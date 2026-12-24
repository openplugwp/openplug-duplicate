// A new version takes the place of a page that is online: what stays, what changes, and what happens when it goes wrong.
import { Browser, check, php, url, wpAsync } from './lib.mjs';
const NS = '\\OpenPlug\\Duplicate\\';
// What a page is made of, for comparing. Not the date of the last change, nor what others keep about it.
const LOOK = `$look=function($i){clean_post_cache($i);wp_cache_flush();$p=get_post($i,ARRAY_A);$m=get_post_meta($i);foreach(array_keys($m) as $k)if(0===strpos($k,'_openplug_duplicate_')||in_array($k,array('_edit_lock','_edit_last','_pingme','_encloseme'),true))unset($m[$k]);ksort($m);$t=wp_get_object_terms($i,array('category','post_tag'),array('fields'=>'names'));sort($t);
return array('stays'=>array($p['ID'],$p['post_name'],$p['post_date'],$p['post_author'],$p['post_parent'],$p['post_status'],$p['comment_count'],get_permalink($i),is_sticky($i)),'texts'=>array($p['post_title'],$p['post_content'],$p['post_excerpt']),'meta'=>$m,'terms'=>$t);};`;
const look = (id) => php(`${LOOK}return $look(${id});`);
const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
const versions = () => php(`return array_values(${NS}new_versions(true));`);

/** A page online, with everything, and a new version of it with everything changed. */
const pair = (name) => php(`
  $id=wp_insert_post(wp_slash(array('post_title'=>'${name} "one" \\\\ x','post_name'=>'${name}','post_content'=>'<!-- wp:paragraph {"x":"a\\u003cb\\\\\\\\c"} --><p>Old C:\\\\dir</p><!-- /wp:paragraph -->','post_excerpt'=>'old','post_status'=>'publish','post_author'=>1,'post_date'=>'2024-05-06 07:08:09','tags_input'=>array('old'))));
  update_post_meta($id,'price','10');update_post_meta($id,'only_old','1');update_post_meta($id,'arr',wp_slash(array('k'=>'a\\\\b "c"')));stick_post($id);
  wp_insert_comment(array('comment_post_ID'=>$id,'comment_content'=>'Nice','comment_approved'=>1));wp_update_comment_count_now($id);
  $n=${NS}start_version(get_post($id));if(is_wp_error($n))return $n->get_error_message();
  wp_update_post(wp_slash(array('ID'=>$n,'post_title'=>'${name} "two" \\\\ y','post_content'=>'<!-- wp:paragraph {"x":"d\\u003ce\\\\\\\\f"} --><p>New D:\\\\dir</p><!-- /wp:paragraph -->','post_excerpt'=>'new')));wp_set_post_tags($n,array('new','fresh'));
  update_post_meta($n,'price','20');delete_post_meta($n,'only_old');update_post_meta($n,'only_new',wp_slash('q\\\\r'));
  return array('page'=>$id,'version'=>$n);`);
/** The new version of a page. */
const versionOf = (page) => php(`$all=${NS}new_versions(true);return isset($all[${page}])?$all[${page}]:0;`);
const publish = (id, more = '') => php(`${more}wp_update_post(array('ID'=>${id},'post_status'=>'publish'));return 1;`);
const before = (page) => php(`global $wpdb;return array_map('intval',$wpdb->get_col("SELECT post_id FROM $wpdb->postmeta WHERE meta_key='_openplug_duplicate_was' AND meta_value='${page}'"));`);

export default async function test(admin) {
  let two = pair('rework-a');
  let old = look(two.page);
  let next = look(two.version);
  check('version: until it is published the page online is the same', same(old.texts[0], 'rework-a "one" \\ x') && !(await new Browser().open('/rework-a/').then((r) => new Browser().follow(r))).text.includes('New D:'), JSON.stringify(old.texts));
  publish(two.version);
  let now = look(two.page);
  check('version: address, date, author, comments and place stay', same(now.stays, old.stays), JSON.stringify([old.stays, now.stays]));
  check('version: texts byte by byte', same(now.texts, next.texts), JSON.stringify([next.texts, now.texts]));
  check('version: custom fields, the taken away too', same(now.meta, next.meta), JSON.stringify([next.meta, now.meta]));
  check('version: terms', now.terms.join() === 'Uncategorized,fresh,new', now.terms);
  check('version: no second page is left', php(`return get_post(${two.version});`) === null && versions().length === 0);
  const [was] = before(two.page);
  const kept = look(was);
  check('version: what was there before is in the Trash, whole', php(`return get_post_status(${was});`) === 'trash' && same(kept.texts, old.texts) && kept.meta.price?.[0] === '10' && kept.meta.only_old?.[0] === '1' && kept.terms.includes('old'), JSON.stringify(kept));

  // And back.
  check('version: put back', php(`$r=${NS}put_back(get_post(${was}));return is_wp_error($r)?$r->get_error_message():$r;`) === two.page);
  now = look(two.page);
  check('version: put back as it was', same(now.stays, old.stays) && same(now.texts, old.texts) && same(now.meta, old.meta) && same(now.terms, old.terms), JSON.stringify([old, now]));
  const [again] = versions();
  check('version: what was online is a version to work on, not lost', same(look(again).texts, next.texts) && same(look(again).meta, next.meta), JSON.stringify(look(again)));
  publish(again);
  check('version: and can go online again', same(look(two.page).texts, next.texts) && before(two.page).length === 1);

  // The database refuses one of the custom fields, half way.
  two = pair('rework-b');
  old = look(two.page);
  next = look(two.version);
  const broken = `$GLOBALS['step']=0;add_filter('query',function($q){global $wpdb,$step;if(0===$step&&0===strpos($q,"DELETE FROM {$wpdb->postmeta} WHERE meta_id IN"))$step=1;elseif($step>0&&$step<=TIMES&&preg_match('/^\\s*INSERT INTO .?'.$wpdb->postmeta.'/i',$q)){$step++;return 'NOT A QUERY';}return $q;});$wpdb=$GLOBALS['wpdb'];$wpdb->suppress_errors(true);`;
  publish(two.version, broken.replace('TIMES', '1'));
  now = look(two.page);
  check('version: refused half way, the page online is as it was', same(now.texts, old.texts) && same(now.meta, old.meta) && same(now.terms, old.terms), JSON.stringify([old, now]));
  check('version: and the work is still there', same(look(two.version).texts, next.texts) && same(look(two.version).meta, next.meta) && versions().includes(two.version) && php(`return get_post_status(${two.version});`) === 'draft', JSON.stringify(look(two.version)));
  publish(two.version, broken.replace('TIMES', '99'));
  const rest = before(two.page);
  check('version: refused also on the way back, what was there is kept', rest.length === 1 && same(look(rest[0]).texts, old.texts) && php(`return get_post_status(${rest[0]});`) === 'draft', JSON.stringify([rest, rest[0] && look(rest[0]), look(two.page)]));
  check('version: and the version too', same(look(two.version).texts, next.texts), JSON.stringify(look(two.version)));

  // Published by the block editor, which then never comes back: WordPress does it alone.
  two = pair('rework-c');
  php(`define('REST_REQUEST',true);wp_update_post(array('ID'=>${two.version},'post_status'=>'publish'));return 1;`);
  check('version: the block editor only takes note', look(two.page).texts[1].includes('Old C:') && php(`return (bool)wp_next_scheduled('openplug_duplicate_replace',array(${two.version}));`));
  php(`wp_set_current_user(0);do_action('openplug_duplicate_replace',${two.version});return 1;`);
  check('version: and WordPress finishes', look(two.page).texts[1].includes('New D:') && php(`return get_post(${two.version});`) === null && !php(`return (bool)wp_next_scheduled('openplug_duplicate_replace',array(${two.version}));`));
  php(`wp_set_current_user(0);do_action('openplug_duplicate_replace',${two.version});return 1;`);
  check('version: once', before(two.page).length === 1);

  // Two at once: the first is still at work when the second comes. The second must not take from what is gone.
  const slow = (code) => wpAsync('eval', `wp_set_current_user(1);add_filter('query',function($q){static $n=0;global $wpdb;if(!$n&&0===strpos($q,"INSERT INTO \`{$wpdb->posts}\`")){$n=1;sleep(6);}return $q;});${code}`);
  const together = async (code) => { const first = slow(code); await new Promise((done) => setTimeout(done, 3000)); const second = await Promise.allSettled([first, wpAsync('eval', `wp_set_current_user(1);${code}`)]); return second.map((r) => String(r.value ?? r.reason).trim().split('\n').pop()); };
  two = pair('rework-two');
  next = look(two.version);
  old = look(two.page);
  const both = await together(`$r=${NS}replace(get_post(${two.version}),get_post(${two.page}));echo "\\n".(is_wp_error($r)?'error':$r);`);
  now = look(two.page);
  check('version: asked twice at once, it is done once', same(now.texts, next.texts) && same(now.meta, next.meta) && before(two.page).length === 1 && both[0] === both[1] && both[0] === String(before(two.page)[0]), JSON.stringify([both, now, before(two.page)]));
  await together(`$r=${NS}put_back(get_post(${before(two.page)[0]}));`);
  now = look(two.page);
  check('version: put back twice at once too', same(now.texts, old.texts) && same(now.meta, old.meta) && versionOf(two.page) > 0, JSON.stringify([now, versionOf(two.page)]));
  php(`wp_delete_post(${versionOf(two.page)},true);return 1;`);
  await together(`$r=${NS}start_version(get_post(${two.page}));`);
  check('version: started twice at once, there is one', php(`global $wpdb;return (int)$wpdb->get_var("SELECT COUNT(*) FROM $wpdb->postmeta WHERE meta_key='_openplug_duplicate_replaces' AND meta_value='${two.page}'");`) === 1);

  // The server dies when the old custom fields are gone and the new ones are not there yet.
  php(`$v=${versionOf(two.page)};wp_update_post(array('ID'=>$v,'post_title'=>'Again'));update_post_meta($v,'price','30');return 1;`);
  next = look(versionOf(two.page));
  try { php(`$gone=false;add_filter('query',function($q)use(&$gone){global $wpdb;if($gone&&0===strpos(trim($q),'INSERT INTO'))posix_kill(getmypid(),9);if(0===strpos($q,"DELETE FROM {$wpdb->postmeta} WHERE meta_id IN"))$gone=true;return $q;});${NS}replace(get_post(${versionOf(two.page)}),get_post(${two.page}));return 1;`); } catch { /* As expected. */ }
  now = look(two.page);
  check('version: killed half way, the custom fields are all there', same(now.meta, old.meta) || same(now.meta, next.meta), JSON.stringify(now.meta));
  publish(versionOf(two.page));
  check('version: and it can be done again', same(look(two.page).texts, next.texts) && same(look(two.page).meta, next.meta) && versionOf(two.page) === 0, JSON.stringify([look(two.page), versionOf(two.page)]));

  // WordPress has done it by itself, and only then the editor asks.
  two = pair('rework-late');
  php(`${NS}replace(get_post(${two.version}),get_post(${two.page}));return 1;`);
  const nonce = (await admin.open('/wp-admin/admin-ajax.php?action=rest-nonce')).text;
  const late = await admin.open('/wp-json/openplug-duplicate/v1/replace', { method: 'POST', headers: { 'content-type': 'application/json', 'x-wp-nonce': nonce }, body: JSON.stringify({ id: two.version, if_pressed: true }) });
  check('version: the editor that comes later is sent to the page', late.status === 200 && JSON.parse(late.text).url.includes(`post=${two.page}&`), late.text);
  check('version: but not a stranger', (await new Browser().open('/wp-json/openplug-duplicate/v1/replace', { method: 'POST', headers: { 'content-type': 'application/json' }, body: JSON.stringify({ id: two.version }) })).status === 401);

  // On a date.
  two = pair('rework-d');
  php(`wp_update_post(array('ID'=>${two.version},'post_status'=>'future','post_date'=>wp_date('Y-m-d H:i:s',time()+3600),'post_date_gmt'=>gmdate('Y-m-d H:i:s',time()+3600),'edit_date'=>true));return 1;`);
  check('version: on a date it waits', php(`return get_post_status(${two.version});`) === 'future' && look(two.page).texts[1].includes('Old C:'), php(`return get_post_status(${two.version});`));
  php(`do_action('publish_future_post',${two.version});return 1;`);
  check('version: not before its time', look(two.page).texts[1].includes('Old C:') && php(`return get_post_status(${two.version});`) === 'future');
  php(`global $wpdb;$wpdb->update($wpdb->posts,array('post_date'=>wp_date('Y-m-d H:i:s',time()-60),'post_date_gmt'=>gmdate('Y-m-d H:i:s',time()-60)),array('ID'=>${two.version}));clean_post_cache(${two.version});wp_set_current_user(0);do_action('publish_future_post',${two.version});return 1;`);
  now = look(two.page);
  check('version: on its day it takes the place, with the date of the page', now.texts[1].includes('New D:') && now.stays[2] === '2024-05-06 07:08:09' && php(`return get_post(${two.version});`) === null, JSON.stringify(now));

  // Whoever can't publish.
  two = pair('rework-e');
  const helper = php(`$u=wp_insert_user(array('user_login'=>'rework','user_pass'=>'x','user_email'=>'rework@example.test','role'=>'contributor'));global $wpdb;$wpdb->update($wpdb->posts,array('post_author'=>$u),array('ID'=>${two.version}));clean_post_cache(${two.version});return $u;`);
  php(`wp_set_current_user(${helper});wp_update_post(array('ID'=>${two.version},'post_status'=>'publish'));return 1;`);
  check('version: who can\'t publish sends it for review', php(`return get_post_status(${two.version});`) === 'pending' && look(two.page).texts[1].includes('Old C:'), php(`return get_post_status(${two.version});`));
  // The page goes away meanwhile: then it is a page like any other.
  php(`wp_trash_post(${two.page});return 1;`);
  publish(two.version);
  check('version: of a page that is gone, it is a page of its own', php(`return get_post_status(${two.version});`) === 'publish');

  // The plugin is turned off with a version waiting for its day.
  two = pair('rework-f');
  php(`wp_update_post(array('ID'=>${two.version},'post_status'=>'future','post_date'=>wp_date('Y-m-d H:i:s',time()+3600),'post_date_gmt'=>gmdate('Y-m-d H:i:s',time()+3600),'edit_date'=>true));${NS}call_back_versions();return 1;`);
  check('version: turned off, it does not become a second page', php(`return get_post_status(${two.version});`) === 'draft');
  php(`require_once ABSPATH.'wp-admin/includes/user.php';wp_delete_user(${helper},1);return 1;`);
}
