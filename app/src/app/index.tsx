import { Redirect } from 'expo-router';
import { ActivityIndicator, View } from 'react-native';

import { Colors } from '../constants/theme';
import { useAuth } from '../lib/auth';
import { homeFor } from '../lib/session';

/** Entry point: send the user to the right place for their sign-in state. */
export default function Index() {
  const { user, loading } = useAuth();

  if (loading) {
    return (
      <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', backgroundColor: Colors.neuBase }}>
        <ActivityIndicator size="large" color={Colors.navy} />
      </View>
    );
  }
  return <Redirect href={homeFor(user) as never} />;
}
